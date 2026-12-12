<?php

declare(strict_types=1);

namespace Tests\Unit\Endpoint\Web;

use App\Enums\Role;
use App\Http\Controllers\Web\ValoWeeklyRankingController;
use App\Models\Member;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ValoWeeklyRankingController::class)]
class ValoWeeklyRankingTest extends EndpointTestAbstract
{
    private function hours(Member $member, string $start, int $hours): void
    {
        TimeEntry::factory()->forOrganization($member->organization)->forMember($member)->create([
            'start' => $start, 'end' => Carbon::parse($start)->addHours($hours), 'type' => 'work',
        ]);
    }

    private function member(string $orgId, string $name): Member
    {
        $user = User::factory()->create(['name' => $name, 'timezone' => 'Europe/Madrid']);

        return Member::factory()->forOrganization(Organization::query()->findOrFail($orgId))->forUser($user)->role(Role::Employee)->create();
    }

    public function test_the_first_open_of_the_week_shows_the_place_and_the_medals_once(): void
    {
        // Arrange: Monday 30 Nov 2026, last week = 23–29 Nov
        Carbon::setTestNow('2026-11-30 08:00:00');
        $data = $this->createUserWithRole(Role::Employee);
        $data->user->name = 'Tiago Behar';
        $data->user->timezone = 'Europe/Madrid';
        $data->user->save();
        $orgId = $data->organization->getKey();
        $diego = $this->member($orgId, 'Diego Romero');
        $salma = $this->member($orgId, 'Salma Benali');
        $this->member($orgId, 'Paul Ortega');
        $this->hours($diego, '2026-11-24 08:00:00', 9);
        $this->hours($salma, '2026-11-25 08:00:00', 7);
        $this->hours($data->member, '2026-11-26 08:00:00', 5);
        // the week before: Tiago was 1st (the only one with hours)
        $this->hours($data->member, '2026-11-17 08:00:00', 10);
        // this week does not give medals yet
        $this->hours($salma, '2026-11-30 06:00:00', 1);

        // Act
        $first = $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.show', [$orgId]));
        $this->actingAs($data->user)->postJson(route('valo.weekly-ranking.seen', [$orgId]))->assertNoContent();
        $second = $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.show', [$orgId]));

        // Assert
        $first->assertOk();
        $first->assertJson([
            'show' => true, 'week_start' => '2026-11-23', 'week_end' => '2026-11-29',
            'position' => 3, 'total' => 5, 'seconds' => 5 * 3600, 'previous_position' => 1,
            'medals' => ['gold' => 1, 'silver' => 0, 'bronze' => 1],
        ]);
        $this->assertSame(['Diego', 'Salma', 'Tiago'], array_column($first->json('podium'), 'name'));
        $this->assertSame([false, false, true], array_column($first->json('podium'), 'is_me'));
        $this->assertSame([1, 0, 1], array_column($first->json('podium'), 'gold'));
        $this->assertSame([9 * 3600, 7 * 3600, 5 * 3600], array_column($first->json('podium'), 'seconds'));
        $this->assertSame('DR', $first->json('podium.0.initials'));
        $second->assertExactJson(['show' => false]);
    }

    public function test_after_a_monday_holiday_it_still_shows_on_tuesday_but_not_without_hours(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Employee);
        $data->user->timezone = 'Europe/Madrid';
        $data->user->save();
        $orgId = $data->organization->getKey();
        $this->hours($data->member, '2026-11-24 08:00:00', 3);

        // Act + Assert: first open of the week on Tuesday
        Carbon::setTestNow('2026-12-01 08:00:00');
        $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.show', [$orgId]))
            ->assertJson(['show' => true, 'week_start' => '2026-11-23']);

        // later that week it does not come back, even without pressing the button
        Carbon::setTestNow('2026-12-03 08:00:00');
        $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.show', [$orgId]))->assertExactJson(['show' => false]);

        // next week, but no hours in the week before
        Carbon::setTestNow('2026-12-07 08:00:00');
        $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.show', [$orgId]))->assertExactJson(['show' => false]);
    }

    public function test_the_profile_shows_the_medals_of_finished_weeks(): void
    {
        // Arrange: Thursday 3 Dec 2026
        Carbon::setTestNow('2026-12-03 18:00:00');
        $data = $this->createUserWithRole(Role::Employee);
        $orgId = $data->organization->getKey();
        $diego = $this->member($orgId, 'Diego Romero');
        // 23–29 Nov: Tiago 1st, Diego 2nd; 16–22 Nov: Diego 1st, Tiago 2nd
        $this->hours($data->member, '2026-11-24 08:00:00', 6);
        $this->hours($diego, '2026-11-25 08:00:00', 2);
        $this->hours($diego, '2026-11-17 08:00:00', 5);
        $this->hours($data->member, '2026-11-18 08:00:00', 1);
        // the current week does not count yet
        $this->hours($data->member, '2026-12-01 08:00:00', 9);

        // Act
        $response = $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.medals', [$orgId]));

        // Assert
        $response->assertExactJson(['medals' => ['gold' => 1, 'silver' => 1, 'bronze' => 0]]);
    }

    public function test_it_does_not_show_when_the_member_already_used_the_app_this_week(): void
    {
        // Arrange: Friday; the member opened the app on Wednesday (before the ranking existed)
        Carbon::setTestNow('2026-12-04 10:00:00');
        $data = $this->createUserWithRole(Role::Employee);
        $orgId = $data->organization->getKey();
        $this->hours($data->member, '2026-11-24 08:00:00', 3);
        Member::query()->whereKey($data->member->getKey())->update(['valo_last_visit_on' => '2026-12-02']);

        // Act
        $response = $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.show', [$orgId]));

        // Assert
        $response->assertExactJson(['show' => false]);
    }

    public function test_the_report_gets_how_many_weeks_each_person_won(): void
    {
        // Arrange
        Carbon::setTestNow('2026-12-03 18:00:00');
        $data = $this->createUserWithRole(Role::Employee);
        $orgId = $data->organization->getKey();
        $diego = $this->member($orgId, 'Diego Romero');
        $this->hours($diego, '2026-11-24 08:00:00', 6);
        $this->hours($data->member, '2026-11-25 08:00:00', 2);
        $this->hours($diego, '2026-11-17 08:00:00', 5);
        // this week does not count yet
        $this->hours($data->member, '2026-12-01 08:00:00', 9);

        // Act
        $response = $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.champions', [$orgId]));

        // Assert
        $response->assertExactJson(['data' => [$diego->user_id => 2]]);
    }

    public function test_a_forgotten_timer_does_not_win_the_week(): void
    {
        // Arrange: Diego left the timer running 30 h; Tiago worked 8 h
        Carbon::setTestNow('2026-12-03 18:00:00');
        $data = $this->createUserWithRole(Role::Employee);
        $orgId = $data->organization->getKey();
        $diego = $this->member($orgId, 'Diego Romero');
        $this->hours($diego, '2026-11-24 08:00:00', 30);
        $this->hours($data->member, '2026-11-25 08:00:00', 8);

        // Act
        $response = $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.champions', [$orgId]));

        // Assert
        $response->assertExactJson(['data' => [$data->user->getKey() => 1]]);
    }

    public function test_the_crown_opens_the_weeks_won_with_hours_and_that_weeks_podium(): void
    {
        // Arrange: Diego won 23–29 Nov (6 h) and 9–15 Nov (4 h); Tiago won 16–22 Nov
        Carbon::setTestNow('2026-12-03 18:00:00');
        $data = $this->createUserWithRole(Role::Employee);
        $orgId = $data->organization->getKey();
        $diego = $this->member($orgId, 'Diego Romero');
        $salma = $this->member($orgId, 'Salma Benali');
        $this->hours($diego, '2026-11-24 08:00:00', 6);
        $this->hours($salma, '2026-11-25 08:00:00', 3);
        $this->hours($data->member, '2026-11-26 08:00:00', 2);
        $this->hours($data->member, '2026-11-17 08:00:00', 8);
        $this->hours($diego, '2026-11-18 08:00:00', 1);
        $this->hours($diego, '2026-11-10 08:00:00', 4);
        // this week does not count yet
        $this->hours($diego, '2026-12-01 08:00:00', 9);

        // Act
        $response = $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.wins', [$orgId, $diego->user_id]));
        $stranger = $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.wins', [$orgId, User::factory()->create()->getKey()]));

        // Assert
        $response->assertOk();
        $response->assertJsonPath('name', 'Diego Romero');
        $response->assertJsonCount(2, 'weeks');
        $response->assertJsonPath('weeks.0.week_start', '2026-11-23');
        $response->assertJsonPath('weeks.0.week_end', '2026-11-29');
        $response->assertJsonPath('weeks.0.seconds', 6 * 3600);
        $this->assertSame(['Diego', 'Salma'], array_slice(array_column($response->json('weeks.0.podium'), 'name'), 0, 2));
        $this->assertSame([6 * 3600, 3 * 3600, 2 * 3600], array_column($response->json('weeks.0.podium'), 'seconds'));
        $this->assertSame([false, false, true], array_column($response->json('weeks.0.podium'), 'is_me'));
        $this->assertSame([2, 0, 1], array_column($response->json('weeks.0.podium'), 'gold'));
        $response->assertJsonPath('weeks.1.week_start', '2026-11-09');
        $stranger->assertNotFound();
    }
}
