<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import { XMarkIcon } from '@heroicons/vue/20/solid';
import { Trophy } from '@lucide/vue';
import { getCurrentOrganizationId } from '@/utils/useUser';
import { medalCount, type RankingMedals, type RankingPodiumStep } from '@/utils/useValoRanking';

// VALO's Time: the first time each member opens the app in a new week (any day), their place in last
// week's ranking (approved design A, "pódio"), once per week. Of the others, only the top 3: name, hours
// and wins.
type Ranking = {
    show: boolean;
    week_start: string;
    week_end: string;
    position: number;
    total: number;
    seconds: number;
    previous_position: number | null;
    podium: RankingPodiumStep[];
    medals: RankingMedals;
    can_open_report: boolean;
};

const data = ref<Ranking | null>(null);
const open = ref(false);

const COLORS = ['#fcd34d', '#c4b5fd', '#7dd3fc'];

onMounted(async () => {
    const organizationId = getCurrentOrganizationId();
    if (!organizationId) {
        return;
    }
    const preview = new URLSearchParams(window.location.search).get('valo_ranking') === 'preview';
    try {
        const response = await axios.get<Ranking>(
            route('valo.weekly-ranking.show', { organizationId, preview: preview ? 1 : 0 })
        );
        if (!response.data.show) {
            return;
        }
        data.value = response.data;
        open.value = true;
        if (!preview) {
            await axios.post(route('valo.weekly-ranking.seen', { organizationId }));
        }
    } catch {
        // never block the app because of the ranking card
    }
});

const weekLabel = computed(() => {
    if (!data.value) {
        return '';
    }
    const day = new Intl.DateTimeFormat('es-ES', { day: 'numeric', timeZone: 'UTC' });
    const dayMonth = new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    });
    const from = new Date(`${data.value.week_start}T00:00:00Z`);
    const to = new Date(`${data.value.week_end}T00:00:00Z`);
    const clean = (text: string) => text.replace('.', '');
    if (from.getUTCMonth() === to.getUTCMonth()) {
        return `${day.format(from)}–${clean(dayMonth.format(to))}`;
    }
    return `${clean(dayMonth.format(from))} – ${clean(dayMonth.format(to))}`;
});

function formatHours(seconds: number) {
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    return m > 0 ? `${h} h ${m} min` : `${h} h`;
}

const hours = computed(() => formatHours(data.value?.seconds ?? 0));

const move = computed(() => {
    const ranking = data.value;
    if (!ranking || ranking.previous_position === null) {
        return null;
    }
    const diff = ranking.previous_position - ranking.position;
    if (diff > 0) {
        return { up: true, count: diff };
    }
    if (diff < 0) {
        return { up: false, count: -diff };
    }
    return { up: null, count: 0 };
});

const myMedals = computed(() => {
    const medals = data.value?.medals;
    if (!medals || medalCount(medals) === 0) {
        return [];
    }
    return [
        { key: 'gold', count: medals.gold },
        { key: 'silver', count: medals.silver },
        { key: 'bronze', count: medals.bronze },
    ].filter((medal) => medal.count > 0);
});

// podium order on screen: 2nd, 1st, 3rd
const steps = computed(() => {
    const podium = data.value?.podium ?? [];
    const order = [1, 0, 2].filter((index) => index < podium.length);
    return order.map((index) => ({
        ...podium[index]!,
        color: COLORS[index]!,
        height: [84, 62, 46][index]!,
        big: index === 0,
    }));
});

function close() {
    open.value = false;
}

function openReport() {
    close();
    router.visit(route('reporting.weekly'));
}
</script>

<template>
    <Teleport to="body">
        <Transition name="valo-rank">
            <div
                v-if="open && data"
                class="valo-rank fixed inset-0 z-[70] flex items-center justify-center px-4"
                data-testid="valo_weekly_ranking"
                @click.self="close">
                <div class="valo-rank-card" role="dialog" aria-modal="true">
                    <div class="flex items-center justify-between">
                        <span class="valo-rank-chip">{{ weekLabel }}</span>
                        <button
                            type="button"
                            class="valo-rank-x"
                            :aria-label="$t('Close')"
                            @click="close">
                            <XMarkIcon class="h-5 w-5" />
                        </button>
                    </div>
                    <div class="mt-4 text-center">
                        <div class="valo-rank-muted text-sm font-semibold">
                            {{ $t('Your place in the team') }}
                        </div>
                        <div class="valo-rank-number">{{ data.position }}º</div>
                        <div class="valo-rank-of">
                            {{ $t('of :count people', { count: String(data.total) }) }}
                        </div>
                        <div class="mt-3 flex flex-wrap justify-center gap-2">
                            <span
                                v-if="move && move.up === true"
                                class="valo-rank-chip valo-rank-up"
                                >▲
                                {{
                                    move.count === 1
                                        ? $t('You moved up 1 place')
                                        : $t('You moved up :count places', {
                                              count: String(move.count),
                                          })
                                }}</span
                            >
                            <span
                                v-else-if="move && move.up === false"
                                class="valo-rank-chip valo-rank-down"
                                >▼
                                {{
                                    move.count === 1
                                        ? $t('You moved down 1 place')
                                        : $t('You moved down :count places', {
                                              count: String(move.count),
                                          })
                                }}</span
                            >
                            <span v-else-if="move" class="valo-rank-chip">{{
                                $t('Same place as last week')
                            }}</span>
                            <span class="valo-rank-chip">{{ hours }}</span>
                        </div>
                    </div>
                    <div v-if="steps.length" class="mt-5 flex items-end justify-center gap-2">
                        <div
                            v-for="step in steps"
                            :key="step.position + step.name"
                            class="valo-rank-step">
                            <div
                                class="valo-rank-av"
                                :class="{ me: step.is_me, big: step.big }"
                                :style="{ background: step.color }">
                                {{ step.initials }}
                            </div>
                            <div class="valo-rank-name" :class="{ me: step.is_me }">
                                {{ step.is_me ? $t('You') : step.name }}
                            </div>
                            <div class="valo-rank-hours">{{ formatHours(step.seconds) }}</div>
                            <div
                                v-if="step.gold > 0"
                                class="valo-rank-wins"
                                :title="$t('Weeks won')">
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
                    <div
                        v-if="myMedals.length"
                        class="valo-rank-medals"
                        data-testid="valo_ranking_my_medals">
                        <span class="valo-rank-muted text-[13px] font-semibold">{{
                            $t('Your medals')
                        }}</span>
                        <span class="flex items-center gap-2.5">
                            <span
                                v-for="medal in myMedals"
                                :key="medal.key"
                                class="flex items-center gap-1 text-[14px] font-bold tabular-nums">
                                <span class="valo-medal sm" :class="medal.key">
                                    <Trophy class="h-3 w-3" :stroke-width="2.4" />
                                </span>
                                {{ medal.count }}
                            </span>
                        </span>
                    </div>
                    <div class="mt-4">
                        <button
                            type="button"
                            class="valo-rank-go"
                            data-testid="valo_weekly_ranking_go"
                            @click="close">
                            {{ $t("Let's go for this week!") }}
                        </button>
                        <button
                            v-if="data.can_open_report"
                            type="button"
                            class="valo-rank-link"
                            @click="openReport">
                            {{ $t('See full report') }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
