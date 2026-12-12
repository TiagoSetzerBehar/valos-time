<script setup lang="ts">
import ActionSection from '@/Components/ActionSection.vue';
import { Trophy } from '@lucide/vue';
import { computed, ref } from 'vue';
import ValoChampionDialog from '@/Components/ValoChampionDialog.vue';
import { getCurrentUser } from '@/utils/useUser';
import { medalCount, useMyMedals } from '@/utils/useValoRanking';

// VALO's Time: the medals of the member in their profile (top 3 of every finished week).
const { data } = useMyMedals();
const weeksOpen = ref(false);
const userId = getCurrentUser().id;
const medals = computed(() => [
    { key: 'gold', label: 'Gold', count: data.value?.gold ?? 0 },
    { key: 'silver', label: 'Silver', count: data.value?.silver ?? 0 },
    { key: 'bronze', label: 'Bronze', count: data.value?.bronze ?? 0 },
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
                <component
                    :is="medal.key === 'gold' && medal.count > 0 ? 'button' : 'div'"
                    v-for="medal in medals"
                    :key="medal.key"
                    :type="medal.key === 'gold' && medal.count > 0 ? 'button' : undefined"
                    class="valo-medal-tile"
                    :class="{ 'valo-medal-tile-btn': medal.key === 'gold' && medal.count > 0 }"
                    :data-testid="'profile_medal_' + medal.key"
                    @click="medal.key === 'gold' && medal.count > 0 && (weeksOpen = true)">
                    <span class="valo-medal" :class="medal.key">
                        <Trophy class="h-5 w-5" :stroke-width="2.2" />
                    </span>
                    <b class="text-2xl font-bold tabular-nums text-text-primary">{{
                        medal.count
                    }}</b>
                    <span class="text-sm text-text-secondary">{{ $t(medal.label) }}</span>
                    <span
                        v-if="medal.key === 'gold' && medal.count > 0"
                        class="text-xs font-semibold text-accent-300"
                        >{{ $t('See weeks') }}</span
                    >
                </component>
            </div>
            <p v-if="data && medalCount(data) === 0" class="mt-4 text-sm text-text-secondary">
                {{ $t('No medals yet. This week can be the first one!') }}
            </p>
            <ValoChampionDialog v-if="weeksOpen" :user-id="userId" @close="weeksOpen = false" />
        </template>
    </ActionSection>
</template>
