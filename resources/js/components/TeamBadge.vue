<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        acronym: string;
        primaryColour?: string | null;
        secondaryColour?: string | null;
        size?: 'sm' | 'md';
    }>(),
    { primaryColour: null, secondaryColour: null, size: 'md' },
);

/** Ink options for the badge, dark first. */
const DARK_INK = '#111827';
const LIGHT_INK = '#FFFFFF';

/**
 * WCAG relative luminance. Kit colours are chosen by clubs, not by a designer
 * picking readable pairs, so the text colour has to be derived: a side playing
 * in yellow needs dark letters, one in navy needs light ones.
 */
function relativeLuminance(hex: string): number {
    const [r, g, b] = [1, 3, 5].map((offset) => {
        const channel = parseInt(hex.slice(offset, offset + 2), 16) / 255;
        return channel <= 0.03928 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

/** WCAG contrast ratio between two hex colours. */
function contrastRatio(a: string, b: string): number {
    const [lighter, darker] = [relativeLuminance(a), relativeLuminance(b)].sort((x, y) => y - x);

    return (lighter + 0.05) / (darker + 0.05);
}

/**
 * Pick whichever ink contrasts more, rather than switching on a luminance
 * threshold. A threshold puts light text on mid-tones like a sky blue, where
 * it lands around 3:1; choosing the better of the two keeps every real kit
 * colour at AA, with the theoretical worst case (mid grey) at 4.49.
 */
function inkFor(background: string): string {
    return contrastRatio(background, DARK_INK) >= contrastRatio(background, LIGHT_INK) ? DARK_INK : LIGHT_INK;
}

const isHex = (value: string | null): value is string => /^#[0-9A-Fa-f]{6}$/.test(value ?? '');

const kitStyle = computed(() => {
    if (!isHex(props.primaryColour)) {
        return undefined;
    }

    return {
        backgroundColor: props.primaryColour,
        color: inkFor(props.primaryColour),
        // The change strip reads as trim rather than a second block of colour.
        boxShadow: isHex(props.secondaryColour) ? `inset 0 0 0 2px ${props.secondaryColour}` : undefined,
    };
});

const sizeClass = computed(() => (props.size === 'sm' ? 'px-1.5 py-0.5 text-xs' : 'px-2 py-1 text-sm'));
</script>

<template>
    <span
        class="shrink-0 rounded font-mono"
        :class="[sizeClass, kitStyle ? 'font-medium' : 'bg-muted text-muted-foreground']"
        :style="kitStyle"
    >
        {{ acronym }}
    </span>
</template>
