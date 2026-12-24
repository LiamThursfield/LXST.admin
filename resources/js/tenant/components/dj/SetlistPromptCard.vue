<script setup lang="ts">
/**
 * Gets a DJ's own AI to help: one connected over MCP gets a prompt to build the set itself. One that
 * isn't gets a list of songs to pick from, and its reply is pasted back to build from.
 */
defineProps<{
    copying: boolean;
    building: boolean;
    replyError?: string;
}>();

const emit = defineEmits<{
    copy: [mode: 'connected' | 'shortlist'];
    build: [order: 'builder' | 'reply'];
}>();

const brief = defineModel<string>('brief', { required: true });
const reply = defineModel<string>('reply', { required: true });

const { trans } = useTrans();

const label = (key: string) => trans(`dj.setlists.builder.prompt.${key}`);

const mode = ref<'connected' | 'shortlist'>('connected');

const modeItems = computed(() =>
    ['connected', 'shortlist'].map((value) => ({
        value,
        label: label(`modes.${value}`),
        description: label(`modes.${value}_help`),
    })),
);

/** Which of the two buttons is waiting. */
const order = ref<'builder' | 'reply'>('builder');

function build(chosen: 'builder' | 'reply') {
    order.value = chosen;
    emit('build', chosen);
}
</script>

<template>
    <UPageCard :title="label('title')" variant="subtle">
        <URadioGroup
            v-model="mode"
            :items="modeItems"
            :aria-label="label('title')"
        />

        <UFormField :label="label('brief')">
            <UTextarea
                v-model="brief"
                :rows="2"
                autoresize
                class="w-full"
                :placeholder="label('brief_placeholder')"
            />
        </UFormField>

        <div class="flex flex-col gap-2">
            <p v-if="mode === 'shortlist'" class="text-muted text-sm">
                {{ label('shares') }}
            </p>
            <UButton
                color="neutral"
                variant="outline"
                icon="i-lucide-copy"
                class="self-start"
                :loading="copying"
                :label="label('copy')"
                @click="emit('copy', mode)"
            />
        </div>

        <template v-if="mode === 'shortlist'">
            <UFormField :label="label('reply')" :error="replyError">
                <UTextarea
                    v-model="reply"
                    :rows="5"
                    :maxrows="12"
                    autoresize
                    class="w-full"
                    :placeholder="label('reply_placeholder')"
                />
            </UFormField>
            <div class="flex flex-wrap gap-2">
                <UButton
                    icon="i-lucide-wand-sparkles"
                    :disabled="!reply.trim() || building"
                    :loading="building && order === 'builder'"
                    :label="label('order_builder')"
                    @click="build('builder')"
                />
                <UButton
                    color="neutral"
                    variant="outline"
                    icon="i-lucide-list-ordered"
                    :disabled="!reply.trim() || building"
                    :loading="building && order === 'reply'"
                    :label="label('order_reply')"
                    @click="build('reply')"
                />
            </div>
        </template>
    </UPageCard>
</template>
