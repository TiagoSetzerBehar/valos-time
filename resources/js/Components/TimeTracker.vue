<script setup lang="ts">
import { ClockIcon, PencilSquareIcon, PlusCircleIcon } from '@heroicons/vue/20/solid';
import { usePage } from '@inertiajs/vue3';
import { type User } from '@/types/models';
import { computed, onMounted, watch } from 'vue';
import {
    getDayJsInstance,
    getLocalizedDayJs,
    getLocalizedDayJsFromMinutes,
} from '@/packages/ui/src/utils/time';
import { useBreaksEnabled } from '@/packages/ui/src/utils/useBreaksEnabled';

import { getLastWorkTimeEntry, useCurrentTimeEntryStore } from '@/utils/useCurrentTimeEntry';
import { storeToRefs } from 'pinia';
import { getCurrentOrganizationId } from '@/utils/useUser';
import { useLocalStorage } from '@vueuse/core';
import { useOrganizationQuery } from '@/utils/useOrganizationQuery';
import { switchOrganization } from '@/utils/useOrganization';
import { useProjectsQuery } from '@/utils/useProjectsQuery';
import { useTasksQuery } from '@/utils/useTasksQuery';
import { useTagsQuery } from '@/utils/useTagsQuery';
import { useClientsQuery } from '@/utils/useClientsQuery';
import { useTagsStore } from '@/utils/useTags';
import { useProjectsStore } from '@/utils/useProjects';
import TimeTrackerControls from '@/packages/ui/src/TimeTracker/TimeTrackerControls.vue';
import type { TimeTrackerMode } from '@/packages/ui/src/TimeTracker/types';
import type {
    CreateClientBody,
    CreateProjectBody,
    CreateTimeEntryBody,
    Project,
    Tag,
} from '@/packages/api/src';
import TimeTrackerRunningInDifferentOrganizationOverlay from '@/packages/ui/src/TimeTracker/TimeTrackerRunningInDifferentOrganizationOverlay.vue';
import TimeTrackerMoreOptionsDropdown from '@/packages/ui/src/TimeTracker/TimeTrackerMoreOptionsDropdown.vue';
import TimeEntryCreateModal from '@/packages/ui/src/TimeEntry/TimeEntryCreateModal.vue';
import ValoStartEarlier from '@/Components/ValoStartEarlier.vue';
import { useClientsStore } from '@/utils/useClients';
import { getOrganizationCurrencyString } from '@/utils/money';
import { isAllowedToPerformPremiumAction } from '@/utils/billing';
import { canCreateProjects } from '@/utils/permissions';
import { ref } from 'vue';
import { useNotificationsStore } from '@/utils/notification';
import { useTimeEntriesMutations } from '@/utils/useTimeEntriesMutations';
import { useTimeEntriesInfiniteQuery } from '@/utils/useTimeEntriesInfiniteQuery';
import { trans } from 'laravel-vue-i18n';

// VALO's Time: `hero` draws the big two-row card of the home screen.
// `manualDay` = the day picked in "Mi semana" (YYYY-MM-DD): "Añadir horas a mano" opens on it.
const props = withDefaults(defineProps<{ hero?: boolean; manualDay?: string }>(), {
    hero: false,
    manualDay: undefined,
});

const page = usePage<{
    auth: {
        user: User;
    };
}>();
const dayjs = getDayJsInstance();

const { organization } = useOrganizationQuery(getCurrentOrganizationId()!);
const breaksEnabled = useBreaksEnabled(organization);

const currentTimeEntryStore = useCurrentTimeEntryStore();
const { currentTimeEntry, isActive, isOnBreak, now } = storeToRefs(currentTimeEntryStore);
const { startLiveTimer, stopLiveTimer, setActiveState, startBreak, resumeWorkAfterBreak } =
    currentTimeEntryStore;

const { projects } = useProjectsQuery();
const { tasks } = useTasksQuery();
const { clients } = useClientsQuery();

const emit = defineEmits<{
    change: [];
}>();

const showManualTimeEntryModal = ref(false);
const showStartEarlier = ref(false);
const manualStart = ref<string | undefined>(undefined);
const manualEnd = ref<string | undefined>(undefined);

function openManualEntry() {
    const today = getLocalizedDayJs().format('YYYY-MM-DD');
    if (props.manualDay && props.manualDay !== today) {
        manualStart.value = getLocalizedDayJsFromMinutes(props.manualDay, 9 * 60)
            .utc()
            .format();
        manualEnd.value = getLocalizedDayJsFromMinutes(props.manualDay, 10 * 60)
            .utc()
            .format();
    } else {
        manualStart.value = getDayJsInstance().utc().subtract(1, 'h').second(0).format();
        manualEnd.value = getDayJsInstance().utc().second(0).format();
    }
    showManualTimeEntryModal.value = true;
}

const { createTimeEntry: createTimeEntryMutation, deleteTimeEntry } = useTimeEntriesMutations();
const { data: timeEntriesData } = useTimeEntriesInfiniteQuery();
const timeEntries = computed(() => timeEntriesData.value?.pages.flatMap((page) => page.data) || []);
const lastWorkTimeEntry = computed(() => getLastWorkTimeEntry(timeEntries.value));
const canResumeAfterBreak = computed(() => lastWorkTimeEntry.value !== null);

watch(isActive, () => {
    if (isActive.value) {
        startLiveTimer();
    } else {
        stopLiveTimer();
    }
    emit('change');
});

onMounted(async () => {
    if (page.props.auth.user.current_team_id) {
        await currentTimeEntryStore.fetchCurrentTimeEntry();
        now.value = dayjs().utc();
    }
});

function updateTimeEntry() {
    if (currentTimeEntry.value.id) {
        useCurrentTimeEntryStore().updateTimer();
    }
}

const isRunningInDifferentOrganization = computed(() => {
    return (
        currentTimeEntry.value.organization_id &&
        getCurrentOrganizationId() &&
        currentTimeEntry.value.organization_id !== getCurrentOrganizationId()
    );
});

async function createProject(project: CreateProjectBody): Promise<Project | undefined> {
    const newProject = await useProjectsStore().createProject(project);
    if (newProject) {
        currentTimeEntry.value.project_id = newProject.id;
    }
    return newProject;
}
async function createClient(client: CreateClientBody) {
    return await useClientsStore().createClient(client);
}

function switchToTimeEntryOrganization() {
    if (currentTimeEntry.value.organization_id) {
        switchOrganization(currentTimeEntry.value.organization_id);
    }
}
async function createTag(tag: string): Promise<Tag | undefined> {
    return await useTagsStore().createTag(tag);
}

async function createTimeEntry(timeEntry: Omit<CreateTimeEntryBody, 'member_id'>) {
    await createTimeEntryMutation(timeEntry);
    showManualTimeEntryModal.value = false;
}

async function resumePreviousWorkAfterBreak() {
    const timeEntry = lastWorkTimeEntry.value;
    if (!timeEntry) {
        return;
    }
    await resumeWorkAfterBreak(timeEntry);
}

async function createTimeEntryFromCurrentEntry() {
    const { start, end, description, project_id, task_id, billable, tags } = currentTimeEntry.value;
    await createTimeEntry({ start, end, description, project_id, task_id, billable, tags });
    currentTimeEntryStore.$reset();
}

const { handleApiRequestNotifications } = useNotificationsStore();

async function discardCurrentTimeEntry() {
    if (currentTimeEntry.value.id) {
        await handleApiRequestNotifications(
            () => deleteTimeEntry(currentTimeEntry.value.id),
            trans('Time entry discarded successfully'),
            trans('Failed to discard time entry')
        );
        await currentTimeEntryStore.fetchCurrentTimeEntry();
    }
}

// Time tracker UI mode is a per-device UI preference, stored client-side and keyed by organization
const timeTrackerMode = useLocalStorage<TimeTrackerMode>(
    `solidtime/time-tracker-mode/${getCurrentOrganizationId()}`,
    'project'
);

function toggleTimeTrackerMode() {
    timeTrackerMode.value = timeTrackerMode.value === 'simple' ? 'project' : 'simple';
}

const { tags } = useTagsQuery();
</script>

<template>
    <ValoStartEarlier v-if="hero" v-model:show="showStartEarlier" />
    <TimeEntryCreateModal
        v-model:show="showManualTimeEntryModal"
        :start="manualStart"
        :end="manualEnd"
        :enable-estimated-time="isAllowedToPerformPremiumAction()"
        :create-project="createProject"
        :create-client="createClient"
        :create-tag="createTag"
        :create-time-entry="createTimeEntry"
        :currency="getOrganizationCurrencyString()"
        :can-create-project="canCreateProjects()"
        :organization-billable-rate="organization?.billable_rate ?? null"
        :projects
        :tasks
        :tags
        :clients></TimeEntryCreateModal>
    <div class="relative pt-1.5">
        <TimeTrackerRunningInDifferentOrganizationOverlay
            v-if="isRunningInDifferentOrganization"
            @switch-organization="
                switchToTimeEntryOrganization
            "></TimeTrackerRunningInDifferentOrganizationOverlay>

        <div class="flex w-full items-center gap-2">
            <div class="flex w-full items-center gap-2">
                <div class="flex-1">
                    <TimeTrackerControls
                        v-model:current-time-entry="currentTimeEntry"
                        v-model:live-timer="now"
                        :create-project
                        :enable-estimated-time="isAllowedToPerformPremiumAction()"
                        :can-create-project="canCreateProjects()"
                        :organization-billable-rate="organization?.billable_rate ?? null"
                        :create-client
                        :clients
                        :tags
                        :tasks
                        :projects
                        :time-entries
                        :create-tag
                        :is-active
                        :hero
                        :is-on-break="isOnBreak"
                        :breaks-enabled="breaksEnabled"
                        :can-resume-after-break="canResumeAfterBreak"
                        :resume-description="lastWorkTimeEntry?.description ?? null"
                        :time-tracker-mode="timeTrackerMode"
                        :currency="getOrganizationCurrencyString()"
                        @start-live-timer="startLiveTimer"
                        @stop-live-timer="stopLiveTimer"
                        @start-timer="setActiveState(true)"
                        @stop-timer="setActiveState(false)"
                        @start-break="startBreak"
                        @resume-after-break="resumePreviousWorkAfterBreak"
                        @update-time-entry="updateTimeEntry"
                        @create-time-entry="createTimeEntryFromCurrentEntry">
                        <template v-if="hero" #extra>
                            <button
                                type="button"
                                class="valo-manual-btn"
                                data-testid="manual_time_entry_button"
                                :title="$t('Create manual time entry')"
                                @click="openManualEntry">
                                <PlusCircleIcon class="w-5 h-5" />
                                <span>{{ $t('Add hours by hand') }}</span>
                            </button>
                        </template>
                        <template v-if="hero" #clock-extra>
                            <button
                                type="button"
                                class="valo-start-orb valo-start-orb-desk"
                                data-testid="start_earlier_button"
                                :title="
                                    isActive ? $t('Change start time') : $t('I started earlier')
                                "
                                :aria-label="
                                    isActive ? $t('Change start time') : $t('I started earlier')
                                "
                                @click="showStartEarlier = true">
                                <ClockIcon class="h-5 w-5" />
                            </button>
                        </template>
                    </TimeTrackerControls>
                </div>
                <button
                    v-if="!hero"
                    type="button"
                    class="hidden sm:flex items-center gap-1.5 h-8 rounded-md px-2.5 text-sm text-text-secondary hover:text-text-primary hover:bg-card-background transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    data-testid="manual_time_entry_button"
                    :title="$t('Create manual time entry')"
                    @click="openManualEntry">
                    <PencilSquareIcon class="w-4 h-4" />
                    <span>{{ $t('Manual') }}</span>
                </button>
                <TimeTrackerMoreOptionsDropdown
                    :has-active-timer="isActive"
                    :time-tracker-mode="timeTrackerMode"
                    :is-on-break="isOnBreak"
                    :breaks-enabled="breaksEnabled"
                    @manual-entry="openManualEntry"
                    @start-break="startBreak"
                    @toggle-time-tracker-mode="toggleTimeTrackerMode"
                    @discard="discardCurrentTimeEntry"></TimeTrackerMoreOptionsDropdown>
            </div>
        </div>
    </div>
</template>
