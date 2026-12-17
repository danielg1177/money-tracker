<script setup>
const props = defineProps({
  open: {
    type: Boolean,
    default: false,
  },
  amount: {
    type: Number,
    default: 0,
  },
  busy: {
    type: Boolean,
    default: false,
  },
  familyPooled: {
    type: Boolean,
    default: true,
  },
});

const emit = defineEmits(['apply', 'pass', 'cancel']);

function formatCurrency(amount) {
  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 2,
  }).format(Number(amount) || 0);
}
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-[60] bg-black/70"
      @click.self="busy ? null : emit('cancel')"
    >
      <div
        class="fixed inset-x-0 bottom-0 max-h-[90dvh] overflow-y-auto rounded-t-2xl border-t border-gray-700 bg-gray-900 px-4 pt-4 pb-[max(1.25rem,env(safe-area-inset-bottom,0px))]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="closeout-excess-title"
      >
        <h3 id="closeout-excess-title" class="text-base font-semibold text-white">
          Close this month
        </h3>
        <p class="mt-2 text-sm leading-relaxed text-gray-300">
          <template v-if="familyPooled">
            Charity is set aside first.
            <span class="font-medium text-sky-300 tabular-nums">{{ formatCurrency(props.amount) }}</span>
            is left after that. That money usually goes to your closeout rules.
          </template>
          <template v-else>
            Gross-income rules still run.
            <span class="font-medium text-sky-300 tabular-nums">{{ formatCurrency(props.amount) }}</span>
            is left after them. That money usually goes to your remaining closeout rules.
          </template>
        </p>
        <p class="mt-2 text-sm leading-relaxed text-gray-400">
          Pass it to next month and it shows up as excess from last month. Next month adds it after
          {{ familyPooled ? 'charity' : 'gross-income rules' }}, so it is not given to charity again.
        </p>

        <div class="mt-4 flex flex-col gap-3">
          <button
            type="button"
            class="min-h-11 w-full rounded-xl bg-green-600 px-4 py-3 text-base font-semibold text-white transition-colors hover:bg-green-700 disabled:opacity-50"
            :disabled="busy"
            @click="emit('apply')"
          >
            Apply closeout rules
          </button>
          <button
            type="button"
            class="min-h-11 w-full rounded-xl bg-sky-700 px-4 py-3 text-base font-semibold text-white transition-colors hover:bg-sky-600 disabled:opacity-50"
            :disabled="busy"
            @click="emit('pass')"
          >
            Pass {{ formatCurrency(props.amount) }} to next month
          </button>
          <button
            type="button"
            class="min-h-11 w-full rounded-xl px-4 py-3 text-base font-medium text-gray-300 transition-colors hover:bg-gray-800 disabled:opacity-50"
            :disabled="busy"
            @click="emit('cancel')"
          >
            Not now
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>
