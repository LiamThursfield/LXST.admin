<script setup lang="ts">
import GigForm from '@/tenant/pages/admin/dj/gig/components/GigForm.vue';
import type { RequestDefaults, SelectItem, TagSetOption } from '@/types';

defineProps<{
    defaultTimezone: string;
    /** The default tag set's tags, which a new gig starts with. */
    defaultTags: string[];
    tagSets: TagSetOption[];
    defaults: RequestDefaults;
    requestsModes: SelectItem[];
}>();
</script>

<template>
    <GigForm
        :default-timezone="defaultTimezone"
        :default-tags="defaultTags"
        :tag-sets="tagSets"
        :defaults="defaults"
        :requests-modes="requestsModes"
    />
</template>
