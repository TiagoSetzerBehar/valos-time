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

    public function test_on_monday_the_member_sees_their_place_once(): void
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
        // the week before: Tiago was 1st
        $this->hours($data->member, '2026-11-17 08:00:00', 10);

        // Act
        $first = $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.show', [$orgId]));
        $this->actingAs($data->user)->postJson(route('valo.weekly-ranking.seen', [$orgId]))->assertNoContent();
        $second = $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.show', [$orgId]));

        // Assert
        $first->assertOk();
        $first->assertJson([
            'show' => true, 'week_start' => '2026-11-23', 'week_end' => '2026-11-29',
            'position' => 3, 'total' => 5, 'seconds' => 5 * 3600, 'previous_position' => 1,
        ]);
        $this->assertSame(['Diego', 'Salma', 'Tiago'], array_column($first->json('podium'), 'name'));
        $this->assertSame([false, false, true], array_column($first->json('podium'), 'is_me'));
        $this->assertSame('DR', $first->json('podium.0.initials'));
        $second->assertExactJson(['show' => false]);
    }

    public function test_it_is_not_shown_on_other_days_or_without_hours(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Employee);
        $data->user->timezone = 'Europe/Madrid';
        $data->user->save();
        $orgId = $data->organization->getKey();

        // Act + Assert: Tuesday
        Carbon::setTestNow('2026-12-01 08:00:00');
        $this->hours($data->member, '2026-11-24 08:00:00', 3);
        $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.show', [$orgId]))->assertExactJson(['show' => false]);

        // Monday, but no hours last week
        Carbon::setTestNow('2026-12-07 08:00:00');
        $this->actingAs($data->user)->getJson(route('valo.weekly-ranking.show', [$orgId]))->assertExactJson(['show' => false]);
    }
}
