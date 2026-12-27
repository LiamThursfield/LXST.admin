<script setup lang="ts">
/** How to import a downloaded playlist into Rekordbox. */
const { trans } = useTrans();

const label = (key: string) => trans(`dj.setlists.rekordbox.${key}`);

const steps = ['file', 'show', 'import', 'no'];
</script>

<template>
    <div class="flex flex-col gap-2 text-sm">
        <p class="text-highlighted font-medium">
            {{ label('steps_title') }}
        </p>
        <ol class="flex list-decimal flex-col gap-1 pl-5">
            <li v-for="step in steps" :key="step">
                {{ label(`steps.${step}`) }}
            </li>
        </ol>
    </div>
</template>
