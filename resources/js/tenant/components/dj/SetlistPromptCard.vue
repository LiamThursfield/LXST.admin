<script setup lang="ts">
import type { SetlistAiMode } from '@/types';

/**
 * Gets a DJ's own AI to help: one connected over MCP gets a prompt to build the set itself. One that
 * isn't gets a list of songs to pick from, and its reply is pasted back to build from. One that has
 * already made a list, e.g. from the exported library, only needs that pasting.
 */
defineProps<{
    mode: SetlistAiMode;
    copying: boolean;
    building: boolean;
    replyError?: string;
}>();

const emit = defineEmits<{
    copy: [];
    build: [order: 'builder' | 'reply'];
}>();

const brief = defineModel<string>('brief', { required: true });
const reply = defineModel<string>('reply', { required: true });

const { trans } = useTrans();

const label = (key: string) => trans(`dj.setlists.builder.prompt.${key}`);

/** Which of the two buttons is waiting. */
const order = ref<'builder' | 'reply'>('builder');

function build(chosen: 'builder' | 'reply') {
    order.value = chosen;
    emit('build', chosen);
}
</script>

<template>
    <UPageCard
        :title="label(`start.${mode}`)"
        :description="label(`start.${mode}_help`)"
        variant="subtle"
    >
        <UFormField v-if="mode !== 'reply'" :label="label('brief')">
            <UTextarea
                v-model="brief"
                :rows="2"
                autoresize
                class="w-full"
                :placeholder="label('brief_placeholder')"
            />
        </UFormField>

        <div v-if="mode !== 'reply'" class="flex flex-col gap-2">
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
                @click="emit('copy')"
            />
        </div>

        <template v-if="mode !== 'connected'">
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
