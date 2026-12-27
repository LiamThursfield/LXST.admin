<script setup lang="ts">
/**
 * The shortest and longest a track or song can be, in minutes, for narrowing a list of them down.
 * Blank for no limit. Always text, as list filters are, though number inputs give numbers.
 */
defineProps<{
    /** Says they're minutes in the inputs, for when nothing next to them does. */
    showUnit?: boolean;
}>();

const min = defineModel<string>('min', { required: true, set: String });
const max = defineModel<string>('max', { required: true, set: String });

const { trans } = useTrans();
</script>

<template>
    <div class="flex items-center gap-2">
        <UInput
            v-model="min"
            class="w-full sm:w-36"
            type="number"
            min="0"
            step="0.5"
            :placeholder="trans('dj.length_range.min')"
            :aria-label="trans('dj.length_range.min')"
        >
            <template v-if="showUnit" #trailing>
                <span class="text-muted text-xs">
                    {{ trans('dj.length_range.unit') }}
                </span>
            </template>
        </UInput>
        <UInput
            v-model="max"
            class="w-full sm:w-36"
            type="number"
            min="0"
            step="0.5"
            :placeholder="trans('dj.length_range.max')"
            :aria-label="trans('dj.length_range.max')"
        >
            <template v-if="showUnit" #trailing>
                <span class="text-muted text-xs">
                    {{ trans('dj.length_range.unit') }}
                </span>
            </template>
        </UInput>
    </div>
</template>
