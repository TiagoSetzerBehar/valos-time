<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Enums\Role;
use App\Enums\TimeEntryType;
use App\Models\Member;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * VALO's Time: every Monday, the first time each member opens the app, a card shows their place in last
 * week's ranking (hours tracked). Only their own hours are shown; of the others, just the top 3 names.
 */
class ValoWeeklyRankingController extends Controller
{
    public function show(Request $request, string $organizationId): JsonResponse
    {
        [$organization, $member, $user] = $this->currentMember($organizationId);
        $preview = $request->boolean('preview');
        $now = CarbonImmutable::now($user->timezone);
        $thisMonday = $now->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
        $lastMonday = $thisMonday->subWeek();

        $seenOn = $member->getAttribute('valo_ranking_seen_on');
        $alreadySeen = $seenOn !== null && CarbonImmutable::parse((string) $seenOn)->format('Y-m-d') === $thisMonday->format('Y-m-d');
        if (! $preview && ($now->dayOfWeekIso !== 1 || $alreadySeen)) {
            return response()->json(['show' => false]);
        }

        $ranking = $this->ranking($organization, $lastMonday, $thisMonday);
        $mine = $ranking[$member->getKey()] ?? null;
        if ($mine === null || ($mine['seconds'] <= 0 && ! $preview)) {
            return response()->json(['show' => false]);
        }
        $previous = $this->ranking($organization, $lastMonday->subWeek(), $lastMonday)[$member->getKey()] ?? null;

        $podium = [];
        foreach ($ranking as $memberId => $row) {
            if ($row['seconds'] <= 0 || count($podium) === 3) {
                break;
            }
            $podium[] = [
                'position' => $row['position'],
                'name' => $row['first_name'],
                'initials' => $row['initials'],
                'is_me' => $memberId === $member->getKey(),
            ];
        }

        return response()->json([
            'show' => true,
            'week_start' => $lastMonday->format('Y-m-d'),
            'week_end' => $thisMonday->subDay()->format('Y-m-d'),
            'position' => $mine['position'],
            'total' => count($ranking),
            'seconds' => $mine['seconds'],
            'previous_position' => $previous !== null && $previous['seconds'] > 0 ? $previous['position'] : null,
            'podium' => $podium,
            'can_open_report' => in_array($member->role, [Role::Owner->value, Role::Admin->value, Role::Manager->value], true),
        ]);
    }

    public function seen(string $organizationId): JsonResponse
    {
        [, $member, $user] = $this->currentMember($organizationId);
        $thisMonday = CarbonImmutable::now($user->timezone)->startOfWeek(CarbonImmutable::MONDAY);
        Member::query()->whereKey($member->getKey())->update(['valo_ranking_seen_on' => $thisMonday->format('Y-m-d')]);

        return response()->json(null, 204);
    }

    /**
     * Members (no placeholders) ordered by tracked work seconds in [from, to), with their place (ties share it).
     *
     * @return array<string, array{seconds: int, position: int, first_name: string, initials: string}>
     */
    private function ranking(Organization $organization, CarbonImmutable $from, CarbonImmutable $to): array
    {
        /** @var array<string, int> $seconds */
        $seconds = DB::table('time_entries')
            ->where('organization_id', '=', $organization->getKey())
            ->whereNotNull('end')
            ->where(function ($query): void {
                $query->whereNull('type')->orWhere('type', '!=', TimeEntryType::Break->value);
            })
            ->where('start', '>=', $from->utc())
            ->where('start', '<', $to->utc())
            ->groupBy('member_id')
            ->selectRaw('member_id, sum(extract(epoch from ("end" - start))) as seconds')
            ->pluck('seconds', 'member_id')
            ->map(fn (mixed $value): int => (int) round((float) $value))
            ->all();

        $rows = Member::query()
            ->where('organization_id', '=', $organization->getKey())
            ->where('role', '!=', Role::Placeholder->value)
            ->with('user:id,name')
            ->get()
            ->map(function (Member $member) use ($seconds): array {
                $name = trim($member->user->name);
                $parts = preg_split('/\s+/u', $name) ?: [$name];

                return [
                    'id' => $member->getKey(),
                    'name' => $name,
                    'seconds' => $seconds[$member->getKey()] ?? 0,
                    'first_name' => $parts[0],
                    'initials' => mb_strtoupper(mb_substr($parts[0], 0, 1).(count($parts) > 1 ? mb_substr((string) end($parts), 0, 1) : '')),
                ];
            })
            ->sort(fn (array $a, array $b): int => [$b['seconds'], $a['name']] <=> [$a['seconds'], $b['name']])
            ->values();

        $ranking = [];
        $position = 0;
        $lastSeconds = null;
        foreach ($rows as $index => $row) {
            if ($row['seconds'] !== $lastSeconds) {
                $position = $index + 1;
                $lastSeconds = $row['seconds'];
            }
            $ranking[$row['id']] = [
                'seconds' => $row['seconds'],
                'position' => $position,
                'first_name' => $row['first_name'],
                'initials' => $row['initials'],
            ];
        }

        return $ranking;
    }

    /**
     * @return array{0: Organization, 1: Member, 2: User}
     */
    private function currentMember(string $organizationId): array
    {
        /** @var User $user */
        $user = Auth::user();
        /** @var Organization $organization */
        $organization = Organization::query()->findOrFail($organizationId);
        /** @var Member|null $member */
        $member = Member::query()
            ->where('organization_id', '=', $organization->getKey())
            ->where('user_id', '=', $user->getKey())
            ->first();
        abort_if($member === null, 403);

        return [$organization, $member, $user];
    }
}
