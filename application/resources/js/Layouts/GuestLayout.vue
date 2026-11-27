<script setup>
import AuthSplitLayout from '@/Layouts/AuthSplitLayout.vue';

defineProps({
    title: {
        type: String,
        default: 'Security Portal — PropertyPro',
    },
    heading: {
        type: String,
        default: 'Welcome to PropertyPro',
    },
    subheading: {
        type: String,
        default: 'Access your legally documented real estate portfolio and dividends.',
    },
});
</script>

<template>
    <AuthSplitLayout
        :title="title"
        :page-heading="heading"
        :page-subheading="subheading"
    >
        <slot />
    </AuthSplitLayout>
</template>
