<template>
  <div :class="open ? 'relative z-40' : 'relative'">
    <div class="flex w-full">
      <button
        type="button"
        class="flex-1 text-center text-white transition-colors disabled:cursor-not-allowed disabled:opacity-50"
        :class="primaryClass"
        :disabled="disabled"
        @click="emit('sync')"
      >
        {{ busy ? busyLabel : label }}
      </button>
      <button
        type="button"
        class="shrink-0 text-white transition-colors disabled:cursor-not-allowed disabled:opacity-50"
        :class="menuButtonClass"
        :disabled="disabled"
        :aria-expanded="open"
        aria-haspopup="menu"
        aria-label="Choose an earlier month to sync"
        @click="emit('toggle')"
      >
        <svg
          class="mx-auto h-5 w-5 transition-transform"
          :class="open ? 'rotate-180' : ''"
          fill="none"
          stroke="currentColor"
          viewBox="0 0 24 24"
          aria-hidden="true"
        >
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
        </svg>
      </button>
    </div>
    <div
      v-if="open"
      class="absolute right-0 top-full z-40 mt-1 w-full overflow-hidden border border-gray-600 bg-gray-800 shadow-lg"
      :class="compact ? 'rounded-lg' : 'rounded-xl'"
      role="menu"
    >
      <button
        v-for="(option, index) in options"
        :key="option.monthsAgo"
        type="button"
        class="flex min-h-[44px] w-full flex-col items-start justify-center px-4 py-2.5 text-left transition-colors hover:bg-gray-700 active:bg-gray-600"
        :class="index > 0 ? 'border-t border-gray-700' : ''"
        role="menuitem"
        @click="emit('select', option.monthsAgo)"
      >
        <span class="text-sm font-semibold text-white">{{ option.title }}</span>
        <span class="text-xs text-gray-400">{{ option.detail }}</span>
      </button>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
  label: { type: String, required: true },
  busyLabel: { type: String, required: true },
  busy: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  open: { type: Boolean, default: false },
  compact: { type: Boolean, default: false },
  options: { type: Array, required: true },
});

const emit = defineEmits(['sync', 'toggle', 'select']);

const primaryClass = computed(() =>
  props.compact
    ? 'min-h-[44px] rounded-l-lg bg-gray-700 px-3 py-2.5 text-sm font-medium hover:bg-gray-600'
    : 'min-h-[48px] rounded-l-xl border border-r-0 border-gray-600 bg-gray-800 px-4 py-3.5 text-base font-semibold hover:bg-gray-700',
);

const menuButtonClass = computed(() =>
  props.compact
    ? 'min-h-[44px] w-11 rounded-r-lg border-l border-gray-600 bg-gray-700 hover:bg-gray-600'
    : 'min-h-[48px] w-12 rounded-r-xl border border-gray-600 bg-gray-800 hover:bg-gray-700',
);
</script>
