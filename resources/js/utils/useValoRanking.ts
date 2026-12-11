import axios from 'axios';
import { computed } from 'vue';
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
