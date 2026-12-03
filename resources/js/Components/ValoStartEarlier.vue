<script setup lang="ts">
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import { storeToRefs } from 'pinia';
import { useMediaQuery } from '@vueuse/core';
import { ChevronDownIcon, ChevronUpIcon } from '@heroicons/vue/20/solid';
import { useCurrentTimeEntryStore } from '@/utils/useCurrentTimeEntry';
import { getLocalizedDayJs, getLocalizedDayJsFromMinutes } from '@/packages/ui/src/utils/time';

// VALO's Time: "I started earlier". Starts the timer from a time already past today
// (or, while it runs, moves its start), so nobody has to add the first minutes by hand.
// Phone: liquid-glass sheet with two wheels (like the iPhone). Computer: two boxes with arrows.
const show = defineModel<boolean>('show', { default: false });

const store = useCurrentTimeEntryStore();
const { currentTimeEntry, isActive } = storeToRefs(store);
const isPhone = useMediaQuery('(max-width: 639px)');

const hour = ref(9);
const minute = ref(0);
const saving = ref(false);
// whether the timer was already running when the sheet opened (fixed while it is open)
const editing = ref(false);
const nowTick = ref(Date.now());
let ticker: ReturnType<typeof setInterval> | undefined;

const pad = (value: number) => String(value).padStart(2, '0');
const time = computed(() => `${pad(hour.value)}:${pad(minute.value)}`);
const chosen = computed(() => hour.value * 60 + minute.value);

const todayKey = computed(() =>
    getLocalizedDayJs(new Date(nowTick.value).toISOString()).format('YYYY-MM-DD')
);
const nowMinutes = computed(() => {
    const now = getLocalizedDayJs(new Date(nowTick.value).toISOString());
    return now.hour() * 60 + now.minute();
});

function setMinutes(total: number) {
    const value = Math.min(Math.max(total, 0), 23 * 60 + 59);
    hour.value = Math.floor(value / 60);
    minute.value = value % 60;
}

watch(show, async (open) => {
    clearInterval(ticker);
    if (!open) {
        return;
    }
    nowTick.value = Date.now();
    ticker = setInterval(() => (nowTick.value = Date.now()), 15000);
    editing.value = isActive.value && !!currentTimeEntry.value.id;
    if (editing.value && currentTimeEntry.value.start) {
        const start = getLocalizedDayJs(currentTimeEntry.value.start);
        setMinutes(start.hour() * 60 + start.minute());
    } else {
        // suggestion: the last quarter of an hour (09:14 -> 09:00)
        setMinutes(Math.floor(nowMinutes.value / 15) * 15);
    }
    await nextTick();
    scrollWheels(false);
});

onUnmounted(() => clearInterval(ticker));

const inFuture = computed(() => chosen.value > nowMinutes.value);
const elapsed = computed(() => {
    if (inFuture.value) {
        return '';
    }
    const minutes = nowMinutes.value - chosen.value;
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    return h > 0 ? `${h} h ${m} min` : `${m} min`;
});

function ago(minutes: number) {
    setMinutes(Math.max(0, nowMinutes.value - minutes));
    scrollWheels(true);
}

// ---- computer: arrows (hour ±1, minutes in steps of 5)
function stepHour(delta: number) {
    hour.value = (hour.value + delta + 24) % 24;
}
function stepMinute(delta: number) {
    const base =
        delta > 0 ? Math.floor(minute.value / 5) * 5 + 5 : Math.ceil(minute.value / 5) * 5 - 5;
    minute.value = (base + 60) % 60;
}
function onWheelBox(event: WheelEvent, kind: 'hour' | 'minute') {
    const delta = event.deltaY < 0 ? 1 : -1;
    if (kind === 'hour') {
        stepHour(delta);
    } else {
        stepMinute(delta);
    }
}

// ---- phone: two scroll wheels
const ITEM = 40;
const HOURS = Array.from({ length: 24 }, (_, index) => index);
const MINUTES = Array.from({ length: 60 }, (_, index) => index);
const hourWheel = ref<HTMLElement | null>(null);
const minuteWheel = ref<HTMLElement | null>(null);
const hourScroll = ref(0);
const minuteScroll = ref(0);
const settleTimers: Record<string, ReturnType<typeof setTimeout> | undefined> = {};
let programmatic = false;

function scrollWheels(smooth: boolean) {
    if (!isPhone.value) {
        return;
    }
    programmatic = true;
    const behavior: ScrollBehavior = smooth ? 'smooth' : 'auto';
    hourWheel.value?.scrollTo({ top: hour.value * ITEM, behavior });
    minuteWheel.value?.scrollTo({ top: minute.value * ITEM, behavior });
    hourScroll.value = hour.value * ITEM;
    minuteScroll.value = minute.value * ITEM;
    setTimeout(() => (programmatic = false), smooth ? 450 : 50);
}

function onWheelScroll(kind: 'hour' | 'minute') {
    const el = kind === 'hour' ? hourWheel.value : minuteWheel.value;
    if (!el) {
        return;
    }
    if (kind === 'hour') {
        hourScroll.value = el.scrollTop;
    } else {
        minuteScroll.value = el.scrollTop;
    }
    if (programmatic) {
        return;
    }
    clearTimeout(settleTimers[kind]);
    settleTimers[kind] = setTimeout(() => {
        const index = Math.round(el.scrollTop / ITEM);
        if (kind === 'hour') {
            hour.value = Math.min(Math.max(index, 0), 23);
        } else {
            minute.value = Math.min(Math.max(index, 0), 59);
        }
    }, 90);
}

function pick(kind: 'hour' | 'minute', value: number) {
    if (kind === 'hour') {
        hour.value = value;
    } else {
        minute.value = value;
    }
    scrollWheels(true);
}

function distanceClass(index: number, scroll: number) {
    const distance = Math.abs(index - scroll / ITEM);
    if (distance < 0.5) {
        return 'sel';
    }
    return distance < 1.5 ? 'near' : '';
}

async function confirm() {
    if (inFuture.value || saving.value) {
        return;
    }
    const start = getLocalizedDayJsFromMinutes(todayKey.value, chosen.value).utc().format();
    saving.value = true;
    const previous = currentTimeEntry.value.start;
    try {
        currentTimeEntry.value.start = start;
        if (editing.value) {
            await store.updateTimer();
        } else {
            await store.setActiveState(true);
        }
        show.value = false;
    } catch {
        if (!editing.value) {
            store.stopLiveTimer();
            currentTimeEntry.value.start = '';
        } else {
            currentTimeEntry.value.start = previous;
        }
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show"
            class="valo-sp fixed inset-0 z-[60] flex items-end justify-center sm:items-center sm:p-4"
            :class="isPhone ? 'valo-sp-glass' : 'valo-sp-solid'"
            data-testid="valo_start_earlier"
            @click.self="show = false">
            <div class="valo-sp-card w-full sm:max-w-[400px]">
                <div v-if="isPhone" class="valo-sp-grab"></div>
                <h2 class="valo-sp-title">
                    {{ editing ? $t('Change start time') : $t('What time did you start?') }}
                </h2>
                <p class="valo-sp-sub">
                    {{
                        isPhone
                            ? $t('Slide to choose the time.')
                            : $t('Use the arrows to choose the time.')
                    }}
                </p>

                <!-- phone: wheels -->
                <div v-if="isPhone" class="valo-sp-wheels" data-testid="valo_start_earlier_wheels">
                    <div class="valo-sp-lens"></div>
                    <div
                        ref="hourWheel"
                        class="valo-sp-wheel"
                        @scroll.passive="onWheelScroll('hour')">
                        <div class="valo-sp-spacer"></div>
                        <button
                            v-for="value in HOURS"
                            :key="value"
                            type="button"
                            :class="distanceClass(value, hourScroll)"
                            @click="pick('hour', value)">
                            {{ pad(value) }}
                        </button>
                        <div class="valo-sp-spacer"></div>
                    </div>
                    <div class="valo-sp-colon">:</div>
                    <div
                        ref="minuteWheel"
                        class="valo-sp-wheel"
                        @scroll.passive="onWheelScroll('minute')">
                        <div class="valo-sp-spacer"></div>
                        <button
                            v-for="value in MINUTES"
                            :key="value"
                            type="button"
                            :class="distanceClass(value, minuteScroll)"
                            @click="pick('minute', value)">
                            {{ pad(value) }}
                        </button>
                        <div class="valo-sp-spacer"></div>
                    </div>
                </div>

                <!-- computer: boxes with arrows -->
                <div v-else class="valo-sp-boxes" data-testid="valo_start_earlier_boxes">
                    <div class="valo-sp-col">
                        <button
                            type="button"
                            class="valo-sp-arrow"
                            :aria-label="$t('Later')"
                            @click="stepHour(1)">
                            <ChevronUpIcon class="h-5 w-5" />
                        </button>
                        <div class="valo-sp-num" @wheel.prevent="onWheelBox($event, 'hour')">
                            {{ pad(hour) }}
                        </div>
                        <button
                            type="button"
                            class="valo-sp-arrow"
                            :aria-label="$t('Earlier')"
                            @click="stepHour(-1)">
                            <ChevronDownIcon class="h-5 w-5" />
                        </button>
                        <div class="valo-sp-lbl">{{ $t('Hour') }}</div>
                    </div>
                    <div class="valo-sp-colon2">:</div>
                    <div class="valo-sp-col">
                        <button
                            type="button"
                            class="valo-sp-arrow"
                            :aria-label="$t('Later')"
                            @click="stepMinute(1)">
                            <ChevronUpIcon class="h-5 w-5" />
                        </button>
                        <div class="valo-sp-num" @wheel.prevent="onWheelBox($event, 'minute')">
                            {{ pad(minute) }}
                        </div>
                        <button
                            type="button"
                            class="valo-sp-arrow"
                            :aria-label="$t('Earlier')"
                            @click="stepMinute(-1)">
                            <ChevronDownIcon class="h-5 w-5" />
                        </button>
                        <div class="valo-sp-lbl">{{ $t('Min') }}</div>
                    </div>
                </div>

                <div class="valo-sp-chips">
                    <button type="button" class="valo-sp-chip" @click="ago(15)">
                        {{ $t(':count min ago', { count: '15' }) }}
                    </button>
                    <button type="button" class="valo-sp-chip" @click="ago(30)">
                        {{ $t(':count min ago', { count: '30' }) }}
                    </button>
                    <button type="button" class="valo-sp-chip" @click="ago(60)">
                        {{ $t('1 hour ago') }}
                    </button>
                </div>
                <p
                    class="valo-sp-info"
                    :class="{ bad: inFuture }"
                    data-testid="valo_start_earlier_info">
                    <template v-if="inFuture">{{ $t('That time has not come yet.') }}</template>
                    <template v-else>{{
                        $t('You have been working for :time', { time: elapsed })
                    }}</template>
                </p>
                <button
                    type="button"
                    class="valo-sp-go"
                    :disabled="inFuture || saving"
                    data-testid="valo_start_earlier_confirm"
                    @click="confirm">
                    {{ editing ? $t('Save') : $t('Start from :time', { time }) }}
                </button>
            </div>
        </div>
    </Teleport>
</template>
