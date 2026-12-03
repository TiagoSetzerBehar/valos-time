<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { storeToRefs } from 'pinia';
import { useCurrentTimeEntryStore } from '@/utils/useCurrentTimeEntry';
import { getLocalizedDayJs, getLocalizedDayJsFromMinutes } from '@/packages/ui/src/utils/time';

// VALO's Time: "I started earlier". Starts the timer from a time already past today
// (or, while it runs, moves its start), so nobody has to add the first minutes by hand.
const show = defineModel<boolean>('show', { default: false });

const store = useCurrentTimeEntryStore();
const { currentTimeEntry, isActive } = storeToRefs(store);

const time = ref('');
const saving = ref(false);
// whether the timer was already running when the sheet opened (fixed while it is open)
const editing = ref(false);
const nowTick = ref(Date.now());
let ticker: ReturnType<typeof setInterval> | undefined;

function toClock(minutes: number): string {
    return `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
}

function minutesOf(clock: string): number | null {
    const match = /^(\d{1,2}):(\d{2})/.exec(clock);
    return match ? Number(match[1]) * 60 + Number(match[2]) : null;
}

const todayKey = computed(() =>
    getLocalizedDayJs(new Date(nowTick.value).toISOString()).format('YYYY-MM-DD')
);
const nowMinutes = computed(() => {
    const now = getLocalizedDayJs(new Date(nowTick.value).toISOString());
    return now.hour() * 60 + now.minute();
});

watch(show, (open) => {
    clearInterval(ticker);
    if (!open) {
        return;
    }
    nowTick.value = Date.now();
    ticker = setInterval(() => (nowTick.value = Date.now()), 15000);
    editing.value = isActive.value && !!currentTimeEntry.value.id;
    if (editing.value && currentTimeEntry.value.start) {
        time.value = getLocalizedDayJs(currentTimeEntry.value.start).format('HH:mm');
    } else {
        // suggestion: the last quarter of an hour (09:14 -> 09:00)
        time.value = toClock(Math.floor(nowMinutes.value / 15) * 15);
    }
});

const chosen = computed(() => minutesOf(time.value));
const inFuture = computed(() => chosen.value !== null && chosen.value > nowMinutes.value);
const elapsed = computed(() => {
    if (chosen.value === null || inFuture.value) {
        return '';
    }
    const minutes = nowMinutes.value - chosen.value;
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    return h > 0 ? `${h} h ${m} min` : `${m} min`;
});

function ago(minutes: number) {
    time.value = toClock(Math.max(0, nowMinutes.value - minutes));
}

async function confirm() {
    if (chosen.value === null || inFuture.value || saving.value) {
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
            class="fixed inset-0 z-[60] flex items-end justify-center bg-black/35 sm:items-center sm:p-4"
            data-testid="valo_start_earlier"
            @click.self="show = false">
            <div
                class="valo-floating-sheet valo-start-sheet w-full border border-card-border bg-default-background shadow-dropdown sm:max-w-sm">
                <div class="valo-tag-sheet-grab sm:hidden"></div>
                <h2 class="px-5 pt-2 text-lg font-semibold text-text-primary sm:pt-5">
                    {{ editing ? $t('Change start time') : $t('What time did you start?') }}
                </h2>
                <p class="px-5 pt-1 text-sm text-text-secondary">
                    {{
                        editing
                            ? $t('The timer will count from this time.')
                            : $t('The timer starts already counting from this time.')
                    }}
                </p>
                <div class="px-5 pt-4">
                    <label class="valo-start-time">
                        <input
                            v-model="time"
                            type="time"
                            :aria-label="$t('Start')"
                            data-testid="valo_start_earlier_time" />
                    </label>
                    <div class="mt-3 flex flex-wrap justify-center gap-2">
                        <button type="button" class="valo-start-chip" @click="ago(15)">
                            {{ $t(':count min ago', { count: '15' }) }}
                        </button>
                        <button type="button" class="valo-start-chip" @click="ago(30)">
                            {{ $t(':count min ago', { count: '30' }) }}
                        </button>
                        <button type="button" class="valo-start-chip" @click="ago(60)">
                            {{ $t('1 hour ago') }}
                        </button>
                    </div>
                    <p
                        class="mt-3 min-h-5 text-center text-sm"
                        :class="inFuture ? 'text-red-500' : 'text-text-secondary'">
                        <template v-if="inFuture">{{ $t('That time has not come yet.') }}</template>
                        <template v-else-if="elapsed">{{
                            $t('You have been working for :time', { time: elapsed })
                        }}</template>
                    </p>
                </div>
                <div class="px-5 pt-3 pb-7 sm:pb-5">
                    <button
                        type="button"
                        class="w-full rounded-full bg-sky-500 py-3.5 text-[15px] font-semibold text-white shadow-card disabled:opacity-50"
                        :disabled="inFuture || chosen === null || saving"
                        data-testid="valo_start_earlier_confirm"
                        @click="confirm">
                        {{
                            editing ? $t('Save') : $t('Start from :time', { time: time || '--:--' })
                        }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
