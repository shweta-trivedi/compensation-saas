<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <!-- Three rising bars: pay that grows fairly. -->
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        :class="className"
        v-bind="$attrs"
    >
        <rect x="3" y="13" width="4.5" height="8" rx="1.25" />
        <rect x="9.75" y="8.5" width="4.5" height="12.5" rx="1.25" />
        <rect x="16.5" y="3" width="4.5" height="18" rx="1.25" />
    </svg>
</template>
