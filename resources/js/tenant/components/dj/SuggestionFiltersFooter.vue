<script setup lang="ts">
/**
 * The buttons below every filter for song suggestions
 */
defineEmits<{ clear: []; done: [] }>();

const { trans } = useTrans();
</script>

<template>
    <div class="flex w-full items-center justify-between gap-2">
        <UButton
            size="lg"
            color="neutral"
            variant="ghost"
            :label="trans('dj.setlists.builder.filters.clear')"
            @click="$emit('clear')"
        />
        <UButton
            size="lg"
            :label="trans('dj.setlists.builder.filters.done')"
            @click="$emit('done')"
        />
    </div>
</template>
