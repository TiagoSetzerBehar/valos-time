<script setup lang="ts">
import ActionSection from '@/Components/ActionSection.vue';
import { Trophy } from '@lucide/vue';
import { computed } from 'vue';
import { useLiveRanking } from '@/utils/useValoRanking';

// VALO's Time: the medals of the member in their profile (top 3 of every finished week).
const { data } = useLiveRanking();
const medals = computed(() => [
    { key: 'gold', label: 'Gold', count: data.value?.medals.gold ?? 0 },
    { key: 'silver', label: 'Silver', count: data.value?.medals.silver ?? 0 },
    { key: 'bronze', label: 'Bronze', count: data.value?.medals.bronze ?? 0 },
]);
</script>

<template>
    <ActionSection data-testid="profile_medals">
        <template #title>{{ $t('My medals') }}</template>
        <template #description>
            {{ $t('Every week, the 3 people who track the most hours win a medal.') }}
        </template>
        <template #content>
            <div class="grid grid-cols-3 gap-3">
                <div
                    v-for="medal in medals"
                    :key="medal.key"
                    class="valo-medal-tile"
                    :data-testid="'profile_medal_' + medal.key">
                    <span class="valo-medal" :class="medal.key">
                        <Trophy class="h-5 w-5" :stroke-width="2.2" />
                    </span>
                    <b class="text-2xl font-bold tabular-nums text-text-primary">{{
                        medal.count
                    }}</b>
                    <span class="text-sm text-text-secondary">{{ $t(medal.label) }}</span>
                </div>
            </div>
            <p
                v-if="data && data.medals.gold + data.medals.silver + data.medals.bronze === 0"
                class="mt-4 text-sm text-text-secondary">
                {{ $t('No medals yet. This week can be the first one!') }}
            </p>
        </template>
    </ActionSection>
</template>
