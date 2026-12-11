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

        // next week, but no hours in the week before
        Carbon::setTestNow('2026-12-07 08:00:00');
        $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.show', [$orgId]))->assertExactJson(['show' => false]);
    }

    public function test_live_shows_who_is_winning_this_week(): void
    {
        // Arrange: Thursday 3 Dec 2026
        Carbon::setTestNow('2026-12-03 18:00:00');
        $data = $this->createUserWithRole(Role::Employee);
        $data->user->name = 'Tiago Behar';
        $data->user->save();
        $orgId = $data->organization->getKey();
        $diego = $this->member($orgId, 'Diego Romero');
        $this->hours($diego, '2026-12-01 08:00:00', 6);
        $this->hours($data->member, '2026-12-02 08:00:00', 4);
        // a finished week Diego won
        $this->hours($diego, '2026-11-24 08:00:00', 2);

        // Act
        $response = $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.live', [$orgId]));

        // Assert
        $response->assertOk();
        $response->assertJson([
            'week_start' => '2026-11-30', 'week_end' => '2026-12-06',
            'position' => 2, 'seconds' => 4 * 3600,
            'medals' => ['gold' => 0, 'silver' => 0, 'bronze' => 0],
        ]);
        $this->assertSame(['Diego', 'Tiago'], array_column($response->json('podium'), 'name'));
        $this->assertSame([1, 0], array_column($response->json('podium'), 'gold'));
        $this->assertArrayNotHasKey('seconds', $response->json('podium.0'));
    }
}
