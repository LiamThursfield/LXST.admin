<script setup lang="ts">
// Imported explicitly, as the generated component types don't include UDrawer
import UDrawer from '@nuxt/ui/components/Drawer.vue';
import { breakpointsTailwind, useBreakpoints } from '@vueuse/core';
import SuggestionFiltersFooter from './SuggestionFiltersFooter.vue';

/**
 * Every filter for song suggestions, in a panel beside them, or one that slides up on a phone. The
 * fields go in the slot, and take effect as they're changed.
 */
defineProps<{
    /** What to say about the filters, instead of only that they take effect straight away. */
    help?: string;
}>();

defineEmits<{ clear: [] }>();

const open = defineModel<boolean>('open', { required: true });

const { trans } = useTrans();

const label = (key: string) => trans(`dj.setlists.builder.filters.${key}`);

const isWide = useBreakpoints(breakpointsTailwind).greaterOrEqual('md');
</script>

<template>
    <USlideover
        v-if="isWide"
        v-model:open="open"
        :title="label('title')"
        :description="help ?? label('help')"
        :ui="{ content: 'sm:max-w-lg' }"
    >
        <template #body>
            <div class="flex flex-col gap-6">
                <slot />
            </div>
        </template>

        <template #footer>
            <SuggestionFiltersFooter
                @clear="$emit('clear')"
                @done="open = false"
            />
        </template>
    </USlideover>

    <!-- Only the handle drags it, so its fields can be scrolled and used -->
    <UDrawer
        v-else
        v-model:open="open"
        handle-only
        :title="label('title')"
        :description="help ?? label('help')"
        close
        :ui="{
            container: 'h-[85dvh] overflow-hidden',
            body: '-mx-1 flex min-h-0 flex-col gap-6 overflow-y-auto px-1',
        }"
    >
        <template #body>
            <slot />
        </template>

        <template #footer>
            <SuggestionFiltersFooter
                @clear="$emit('clear')"
                @done="open = false"
            />
        </template>
    </UDrawer>
</template>
