<script setup lang="ts">
import SuggestionFiltersFooter from './SuggestionFiltersFooter.vue';

/**
 * Every filter for song suggestions, in a panel beside them. The fields go in the slot, and take effect
 * as they're changed.
 */
defineEmits<{ clear: [] }>();

const open = defineModel<boolean>('open', { required: true });

const { trans } = useTrans();

const label = (key: string) => trans(`dj.setlists.builder.filters.${key}`);
</script>

<template>
    <USlideover
        v-model:open="open"
        :title="label('title')"
        :description="label('help')"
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
</template>
