<script setup lang="ts">
import { computed } from 'vue';
import { Trophy } from '@lucide/vue';
import { formatRankHours, type RankingPodiumStep } from '@/utils/useValoRanking';

// VALO's Time: the top 3 of a week on a podium (2nd, 1st, 3rd), with hours and weeks won.
const props = defineProps<{ podium: RankingPodiumStep[] }>();

const COLORS = ['#fcd34d', '#c4b5fd', '#7dd3fc'];

const steps = computed(() => {
    const order = [1, 0, 2].filter((index) => index < props.podium.length);
    // colour and height follow the place, so a tie for 1st shows two equal gold steps
    return order.map((index) => {
        const step = props.podium[index]!;
        const place = Math.min(Math.max(step.position, 1), 3) - 1;
        return {
            ...step,
            color: COLORS[place]!,
            height: [84, 62, 46][place]!,
            big: place === 0,
        };
    });
});
</script>

<template>
    <div v-if="steps.length" class="flex items-end justify-center gap-2" data-testid="valo_podium">
        <div v-for="step in steps" :key="step.position + step.name" class="valo-rank-step">
            <div
                class="valo-rank-av"
                :class="{ me: step.is_me, big: step.big }"
                :style="{ background: step.color }">
                {{ step.initials }}
            </div>
            <div class="valo-rank-name" :class="{ me: step.is_me }">
                {{ step.is_me ? $t('You') : step.name }}
            </div>
            <div class="valo-rank-hours">{{ formatRankHours(step.seconds) }}</div>
            <div v-if="step.gold > 0" class="valo-rank-wins" :title="$t('Weeks won')">
                <Trophy class="h-3 w-3" :stroke-width="2.4" />{{ step.gold }}
            </div>
            <div
                class="valo-rank-block"
                :class="{ me: step.is_me }"
                :style="{ height: step.height + 'px' }">
                {{ step.position }}
            </div>
        </div>
    </div>
</template>
