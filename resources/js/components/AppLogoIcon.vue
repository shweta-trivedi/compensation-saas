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
    <!--
        Brand mark: a ring (fair, balanced pay) opening at the top right, where a rising
        arrow (growth) breaks out. Drawn with lines in the current text colour, so it works
        on gold, navy or white. To use a designer's logo later, replace this file only.
    -->
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        :class="className"
        v-bind="$attrs"
        role="img"
        aria-label="Logo"
    >
        <circle
            cx="12"
            cy="12"
            r="8.5"
            fill="none"
            stroke="currentColor"
            stroke-width="2.2"
            stroke-linecap="round"
            stroke-dasharray="40 13.4"
        />
        <polyline
            points="6.5 15.5 10.5 11.5 13.2 14.2 19 8.4"
            fill="none"
            stroke="currentColor"
            stroke-width="2.2"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
        <polyline
            points="15 8.2 19.2 8.2 19.2 12.4"
            fill="none"
            stroke="currentColor"
            stroke-width="2.2"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
    </svg>
</template>
