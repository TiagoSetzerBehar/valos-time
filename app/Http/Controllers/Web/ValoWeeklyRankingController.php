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
 * VALO's Time: the first time each member opens the app in a new week (any day, so a Monday holiday does
 * not hide it, but never again once they used the app that week), a card shows their place in last week's
 * ranking. The top 3 of every finished week win a
 * medal (gold, silver, bronze), counted on the fly so hours added later are always taken into account.
 * Forgotten timers (more than 16 h in a row) do not count, like in the weekly report.
 * Of the others, only the top 3 are shown: name, hours and gold medals.
 */
class ValoWeeklyRankingController extends Controller
{
    public function show(Request $request, string $organizationId): JsonResponse
    {
        [$organization, $member] = $this->currentMember($organizationId);
        $preview = $request->boolean('preview');
        $thisMonday = $this->thisMonday();
        $lastMonday = $thisMonday->subWeek();

        $week = $thisMonday->format('Y-m-d');
        $seenOn = $member->getAttribute('valo_ranking_seen_on');
        $lastVisit = $member->getAttribute('valo_last_visit_on');
        $alreadySeen = $seenOn !== null && CarbonImmutable::parse((string) $seenOn)->format('Y-m-d') >= $week;
        $visitedThisWeek = $lastVisit !== null && CarbonImmutable::parse((string) $lastVisit)->format('Y-m-d') >= $week;
        if (! $preview) {
            Member::query()->whereKey($member->getKey())
                ->update(['valo_last_visit_on' => CarbonImmutable::now($this->timezone())->format('Y-m-d')]);
            if ($alreadySeen || $visitedThisWeek) {
                return response()->json(['show' => false]);
            }
        }

        $ranking = $this->ranking($organization, $lastMonday, $thisMonday);
        $mine = $ranking[$member->getKey()] ?? null;
        if ($mine === null || ($mine['seconds'] <= 0 && ! $preview)) {
            return response()->json(['show' => false]);
        }
        $previous = $this->ranking($organization, $lastMonday->subWeek(), $lastMonday)[$member->getKey()] ?? null;
        $medals = $this->medals($organization, $thisMonday);

        return response()->json([
            'show' => true,
            'week_start' => $lastMonday->format('Y-m-d'),
            'week_end' => $thisMonday->subDay()->format('Y-m-d'),
            'position' => $mine['position'],
            'total' => count($ranking),
            'seconds' => $mine['seconds'],
            'previous_position' => $previous !== null && $previous['seconds'] > 0 ? $previous['position'] : null,
            'podium' => $this->podium($ranking, $member, $medals),
            'medals' => $medals[$member->getKey()] ?? self::NO_MEDALS,
            'can_open_report' => in_array($member->role, [Role::Owner->value, Role::Admin->value, Role::Manager->value], true),
        ]);
    }

    /**
     * The medals of the member, for their profile.
     */
    public function myMedals(string $organizationId): JsonResponse
    {
        [$organization, $member] = $this->currentMember($organizationId);

        return response()->json([
            'medals' => $this->medals($organization, $this->thisMonday())[$member->getKey()] ?? self::NO_MEDALS,
        ]);
    }

    /**
     * How many weeks each person finished 1st (by user id), for the crowns in the weekly report.
     */
    public function champions(string $organizationId): JsonResponse
    {
        [$organization] = $this->currentMember($organizationId);
        $medals = $this->medals($organization, $this->thisMonday());
        $userIds = Member::query()
            ->whereIn('id', array_keys($medals))
            ->pluck('user_id', 'id');

        $champions = [];
        foreach ($medals as $memberId => $medal) {
            $userId = $userIds[$memberId] ?? null;
            if ($medal['gold'] > 0 && is_string($userId)) {
                $champions[$userId] = $medal['gold'];
            }
        }

        return response()->json(['data' => (object) $champions]);
    }

    public function seen(string $organizationId): JsonResponse
    {
        [, $member] = $this->currentMember($organizationId);
        Member::query()->whereKey($member->getKey())->update(['valo_ranking_seen_on' => $this->thisMonday()->format('Y-m-d')]);

        return response()->json(null, 204);
    }

    private const NO_MEDALS = ['gold' => 0, 'silver' => 0, 'bronze' => 0];

    /**
     * One clock for everybody, so all members see the same weeks and the same winners.
     */
    private function timezone(): string
    {
        return (string) config('valo.ranking_timezone', 'Europe/Madrid');
    }

    private function thisMonday(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone())->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
    }

    /**
     * @param  array<string, array{seconds: int, position: int, first_name: string, initials: string}>  $ranking
     * @param  array<string, array{gold: int, silver: int, bronze: int}>  $medals
     * @return list<array{position: int, name: string, initials: string, is_me: bool, seconds: int, gold: int}>
     */
    private function podium(array $ranking, Member $member, array $medals): array
    {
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
                'seconds' => $row['seconds'],
                'gold' => $medals[$memberId]['gold'] ?? 0,
            ];
        }

        return $podium;
    }

    /**
     * Medals of every member: places 1–3 of every finished week (before $until) with hours. Ties share the
     * place, so they share the medal too.
     *
     * @return array<string, array{gold: int, silver: int, bronze: int}>
     */
    private function medals(Organization $organization, CarbonImmutable $until): array
    {
        $rows = DB::select(<<<'SQL'
            select member_id, place, count(*) as total from (
                select member_id, rank() over (partition by week order by seconds desc) as place from (
                    select te.member_id,
                        date_trunc('week', (te.start at time zone 'UTC') at time zone ?) as week,
                        round(sum(extract(epoch from (te."end" - te.start)))) as seconds
                    from time_entries te
                    join members m on m.id = te.member_id
                    where te.organization_id = ?
                        and te."end" is not null
                        and (te.type is null or te.type <> ?)
                        and m.role <> ?
                        and extract(epoch from (te."end" - te.start)) <= ?
                        and te.start < ?
                    group by te.member_id, week
                ) weeks
                where seconds > 0
            ) places
            where place <= 3
            group by member_id, place
            SQL, [
            $this->timezone(),
            $organization->getKey(),
            TimeEntryType::Break->value,
            Role::Placeholder->value,
            ValoLongEntryController::LIMIT_SECONDS,
            $until->utc()->format('Y-m-d H:i:s'),
        ]);

        $medals = [];
        foreach ($rows as $row) {
            /** @var object{member_id: string, place: int|string, total: int|string} $row */
            $key = match ((int) $row->place) {
                1 => 'gold',
                2 => 'silver',
                default => 'bronze',
            };
            $medals[$row->member_id] ??= self::NO_MEDALS;
            $medals[$row->member_id][$key] = (int) $row->total;
        }

        return $medals;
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
            // a forgotten timer (more than 16 h in a row) does not count, like in the weekly report
            ->whereRaw('extract(epoch from ("end" - start)) <= ?', [ValoLongEntryController::LIMIT_SECONDS])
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
