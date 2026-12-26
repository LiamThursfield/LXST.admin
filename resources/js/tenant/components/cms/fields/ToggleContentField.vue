<script setup lang="ts">
import type { TemplateFieldData } from '@/types';

/**
 * An on/off switch. Off is kept as nothing, as it's stored, so switching it on and off again isn't
 * a change and an untouched optional component stays empty.
 */
defineProps<{
    field: TemplateFieldData;
    disabled?: boolean;
}>();

const value = defineModel<boolean | null>({ default: null });

const isOn = computed({
    get: () => value.value === true,
    set: (on: boolean) => {
        value.value = on ? true : null;
    },
});
</script>

<template>
    <USwitch v-model="isOn" :disabled="disabled" />
</template>
