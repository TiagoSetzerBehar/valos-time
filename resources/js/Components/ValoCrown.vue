<script setup lang="ts">
import { ref } from 'vue';
import ValoChampionDialog from '@/Components/ValoChampionDialog.vue';

// VALO's Time: a small crown on top of a person's avatar with how many weeks they finished 1st.
// Tap it to see those weeks, the hours and the podium of each one.
const props = defineProps<{ count: number; userId: string }>();
const open = ref(false);

function show(event: Event) {
    event.preventDefault();
    event.stopPropagation();
    open.value = true;
}
</script>

<template>
    <span
        class="valo-crown"
        role="button"
        tabindex="0"
        :title="$t('Champion of the week :count times', { count: String(props.count) })"
        :aria-label="$t('Champion of the week :count times', { count: String(props.count) })"
        data-testid="valo_crown"
        @click="show"
        @keydown.enter="show"
        @keydown.space="show">
        <svg width="15" height="12" viewBox="2 2 20 17" aria-hidden="true">
            <path
                d="M11.562 3.266a.5.5 0 0 1 .876 0L15.39 8.87a1 1 0 0 0 1.516.294L21.183 5.5a.5.5 0 0 1 .798.519l-2.834 10.246a1 1 0 0 1-.956.734H5.81a1 1 0 0 1-.957-.734L2.02 6.02a.5.5 0 0 1 .798-.519l4.276 3.664a1 1 0 0 0 1.516-.294z" />
        </svg>
        <b>{{ props.count }}</b>
    </span>
    <ValoChampionDialog v-if="open" :user-id="props.userId" @close="open = false" />
</template>
