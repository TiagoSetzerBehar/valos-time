<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { XMarkIcon } from '@heroicons/vue/20/solid';
import ValoPodium from '@/Components/ValoPodium.vue';
import { formatRankHours, rankWeekLabel, useChampionWins } from '@/utils/useValoRanking';

// VALO's Time: opened from a crown. The weeks the person finished 1st (newest first), with their hours,
// and the podium of the chosen week.
const props = defineProps<{ userId: string }>();
const emit = defineEmits<{ close: [] }>();

const { data, isLoading, isError } = useChampionWins(() => props.userId);
const selected = ref(0);
watch(
    () => props.userId,
    () => (selected.value = 0)
);
const week = computed(() => data.value?.weeks[selected.value] ?? null);
const count = computed(() => data.value?.weeks.length ?? 0);
</script>

<template>
    <Teleport to="body">
        <div
            class="valo-rank fixed inset-0 z-[70] flex items-center justify-center px-4"
            data-testid="valo_champion_dialog"
            @click.self="emit('close')"
            @keydown.esc="emit('close')">
            <div class="valo-rank-card" role="dialog" aria-modal="true">
                <div class="flex items-center justify-between">
                    <span class="valo-rank-chip valo-champ-chip">
                        <svg width="15" height="12" viewBox="2 2 20 17" aria-hidden="true">
                            <path
                                d="M11.562 3.266a.5.5 0 0 1 .876 0L15.39 8.87a1 1 0 0 0 1.516.294L21.183 5.5a.5.5 0 0 1 .798.519l-2.834 10.246a1 1 0 0 1-.956.734H5.81a1 1 0 0 1-.957-.734L2.02 6.02a.5.5 0 0 1 .798-.519l4.276 3.664a1 1 0 0 0 1.516-.294z" />
                        </svg>
                        {{
                            count === 1
                                ? $t('Champion of the week 1 time')
                                : $t('Champion of the week :count times', { count: String(count) })
                        }}
                    </span>
                    <button
                        type="button"
                        class="valo-rank-x"
                        :aria-label="$t('Close')"
                        @click="emit('close')">
                        <XMarkIcon class="h-5 w-5" />
                    </button>
                </div>

                <p v-if="isLoading" class="valo-rank-muted py-10 text-center text-sm">
                    {{ $t('Loading...') }}
                </p>
                <p v-else-if="isError || !data" class="valo-rank-muted py-10 text-center text-sm">
                    {{ $t('Could not load the weeks. Try again in a moment.') }}
                </p>
                <template v-else>
                    <h2 class="valo-champ-name">{{ data.name }}</h2>
                    <div class="valo-rank-muted mt-4 text-[13px] font-semibold">
                        {{ $t('Weeks won') }}
                    </div>
                    <div class="valo-champ-weeks" data-testid="valo_champion_weeks">
                        <button
                            v-for="(item, index) in data.weeks"
                            :key="item.week_start"
                            type="button"
                            class="valo-champ-week"
                            :class="{ on: index === selected }"
                            :aria-pressed="index === selected"
                            @click="selected = index">
                            <span>{{ rankWeekLabel(item.week_start, item.week_end) }}</span>
                            <b>{{ formatRankHours(item.seconds) }}</b>
                        </button>
                    </div>
                    <template v-if="week">
                        <div class="valo-rank-muted mt-5 text-center text-[13px] font-semibold">
                            {{
                                $t('Podium of :week', {
                                    week: rankWeekLabel(week.week_start, week.week_end),
                                })
                            }}
                        </div>
                        <ValoPodium class="mt-3" :podium="week.podium" />
                    </template>
                </template>
            </div>
        </div>
    </Teleport>
</template>
