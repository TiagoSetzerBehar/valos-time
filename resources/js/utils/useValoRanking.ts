import axios from 'axios';
import { computed, toValue, type MaybeRefOrGetter } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { getCurrentOrganizationId } from '@/utils/useUser';

/** VALO's Time: weekly ranking. The top 3 of every finished week win a medal. */
export type RankingMedals = { gold: number; silver: number; bronze: number };

export type RankingPodiumStep = {
    position: number;
    name: string;
    initials: string;
    is_me: boolean;
    seconds: number;
    /** weeks this person won */
    gold: number;
};

/** The medals of the current member (for their profile). */
export function useMyMedals() {
    return useQuery({
        queryKey: computed(() => ['valoMedals', getCurrentOrganizationId()]),
        queryFn: async () => {
            const response = await axios.get<{ medals: RankingMedals }>(
                route('valo.weekly-ranking.medals', { organizationId: getCurrentOrganizationId() })
            );
            return response.data.medals;
        },
        enabled: computed(() => !!getCurrentOrganizationId()),
        staleTime: 1000 * 60,
    });
}

export function medalCount(medals: RankingMedals | undefined): number {
    return medals ? medals.gold + medals.silver + medals.bronze : 0;
}

/** How many weeks each person finished 1st, by user id (crowns in the weekly report). */
export function useChampions() {
    return useQuery({
        queryKey: computed(() => ['valoChampions', getCurrentOrganizationId()]),
        queryFn: async () => {
            const response = await axios.get<{ data: Record<string, number> }>(
                route('valo.weekly-ranking.champions', {
                    organizationId: getCurrentOrganizationId(),
                })
            );
            return response.data.data;
        },
        enabled: computed(() => !!getCurrentOrganizationId()),
        staleTime: 1000 * 60 * 5,
    });
}

export type ChampionWeek = {
    week_start: string;
    week_end: string;
    seconds: number;
    podium: RankingPodiumStep[];
};

/** The weeks a person finished 1st, newest first, with their hours and that week's podium. */
export function useChampionWins(userId: MaybeRefOrGetter<string>) {
    return useQuery({
        queryKey: computed(() => ['valoChampionWins', getCurrentOrganizationId(), toValue(userId)]),
        queryFn: async () => {
            const response = await axios.get<{ name: string; weeks: ChampionWeek[] }>(
                route('valo.weekly-ranking.wins', {
                    organizationId: getCurrentOrganizationId(),
                    userId: toValue(userId),
                })
            );
            return response.data;
        },
        enabled: computed(() => !!getCurrentOrganizationId() && !!toValue(userId)),
        staleTime: 1000 * 60 * 5,
    });
}

/** "7 h 30 min" / "8 h" */
export function formatRankHours(seconds: number): string {
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    return m > 0 ? `${h} h ${m} min` : `${h} h`;
}

/** "23–29 nov" / "30 nov – 6 dic" (dates are YYYY-MM-DD) */
export function rankWeekLabel(weekStart: string, weekEnd: string): string {
    const day = new Intl.DateTimeFormat('es-ES', { day: 'numeric', timeZone: 'UTC' });
    const dayMonth = new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    });
    const from = new Date(`${weekStart}T00:00:00Z`);
    const to = new Date(`${weekEnd}T00:00:00Z`);
    const clean = (text: string) => text.replace('.', '');
    if (from.getUTCMonth() === to.getUTCMonth()) {
        return `${day.format(from)}–${clean(dayMonth.format(to))}`;
    }
    return `${clean(dayMonth.format(from))} – ${clean(dayMonth.format(to))}`;
}
