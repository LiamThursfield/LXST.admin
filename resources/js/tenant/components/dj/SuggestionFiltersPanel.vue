<script setup lang="ts">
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
            <div class="flex w-full items-center justify-between gap-2">
                <UButton
                    size="lg"
                    color="neutral"
                    variant="ghost"
                    :label="label('clear')"
                    @click="$emit('clear')"
                />
                <UButton
                    size="lg"
                    :label="label('done')"
                    @click="open = false"
                />
            </div>
        </template>
    </USlideover>
</template>
