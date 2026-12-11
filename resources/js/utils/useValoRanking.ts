import axios from 'axios';
import { computed, ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { getCurrentOrganizationId } from '@/utils/useUser';

/** VALO's Time: weekly ranking. The top 3 of every finished week win a medal. */
export type RankingMedals = { gold: number; silver: number; bronze: number };

export type RankingPodiumStep = {
    position: number;
    name: string;
    initials: string;
    is_me: boolean;
    /** weeks this person won */
    gold: number;
};

export type LiveRanking = {
    week_start: string;
    week_end: string;
    /** null while the member has no hours this week */
    position: number | null;
    total: number;
    seconds: number;
    podium: RankingPodiumStep[];
    medals: RankingMedals;
};

/** Set to true to open the ranking card with "who is winning" this week. */
export const liveRankingOpen = ref(false);

export function useLiveRanking(enabled = computed(() => true)) {
    return useQuery({
        queryKey: computed(() => ['valoRankingLive', getCurrentOrganizationId()]),
        queryFn: async () => {
            const response = await axios.get<LiveRanking>(
                route('valo.weekly-ranking.live', { organizationId: getCurrentOrganizationId() })
            );
            return response.data;
        },
        enabled: computed(() => !!getCurrentOrganizationId() && enabled.value),
        staleTime: 1000 * 60,
    });
}

export function medalCount(medals: RankingMedals | undefined): number {
    return medals ? medals.gold + medals.silver + medals.bronze : 0;
}
