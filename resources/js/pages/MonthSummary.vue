<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useApi } from '../composables/useApi';
import { useSelectedMonth } from '../composables/useSelectedMonth';
import { categoryRowTypeBarStyle } from '../support/transactionTypeBar.js';
import { buildQuickSelectMonths, monthNames, parseYearMonth } from '../support/yearMonth.js';
import { isFamilyPooledCloseout as closeoutModeIsFamilyPooled } from '../support/closeoutMode.js';
import CloseoutExcessSheet from '../components/CloseoutExcessSheet.vue';

const route = useRoute();
const router = useRouter();
const { get, post, del, loading, error } = useApi();
const { selectedMonth, setSelectedMonth } = useSelectedMonth();

const summary = ref(null);
const currentUser = ref(null);
const isClosing = ref(false);
const excessSheetOpen = ref(false);
const excessSheetAction = ref('hard');
const selectedMonthFilter = ref(parseYearMonth(route.params.yearMonth) || selectedMonth.value);

const currentYear = computed(() => Number.parseInt(String(selectedMonthFilter.value).split('-')[0] || '0', 10));
const currentMonth = computed(() => Number.parseInt(String(selectedMonthFilter.value).split('-')[1] || '0', 10));
const monthLabel = computed(() => `${monthNames[(currentMonth.value || 1) - 1]} ${currentYear.value} Summary`);

const quickSelectMonths = computed(() => buildQuickSelectMonths());

async function loadSummaryForSelectedMonth() {
  const monthValue = parseYearMonth(selectedMonthFilter.value);
  if (!monthValue) {
    summary.value = null;
    return;
  }
  const [year, month] = monthValue.split('-').map(Number);
  const response = await get(`/month-summary?year=${year}&month=${month}`);
  if (response) {
    summary.value = response;
  }
}

onMounted(async () => {
  await fetchCurrentUser();
  const parsed = parseYearMonth(route.params.yearMonth);
  if (parsed) {
    selectedMonthFilter.value = parsed;
    setSelectedMonth(parsed);
    await loadSummaryForSelectedMonth();
    return;
  }
  selectedMonthFilter.value = selectedMonth.value;
  await router.replace(`/month-summary/${selectedMonth.value}`);
});

watch(
  () => route.params.yearMonth,
  async (nextYearMonth) => {
    const parsed = parseYearMonth(nextYearMonth);
    if (!parsed) {
      return;
    }
    const shouldReload = parsed !== selectedMonthFilter.value || !summary.value;
    selectedMonthFilter.value = parsed;
    setSelectedMonth(parsed);
    if (!shouldReload) {
      return;
    }
    await loadSummaryForSelectedMonth();
  }
);

async function handleMonthFilterChange() {
  const parsed = parseYearMonth(selectedMonthFilter.value);
  if (!parsed) {
    return;
  }

  setSelectedMonth(parsed);

  // Always refresh immediately from the selected month value.
  await loadSummaryForSelectedMonth();

  if (parsed !== route.params.yearMonth) {
    await router.push(`/month-summary/${parsed}`);
  }
}

async function fetchCurrentUser() {
  try {
    currentUser.value = await get('/user');
  } catch (err) {
    console.error('Failed to fetch current user:', err);
  }
}

// Currency formatter
const formatCurrency = (amount) => {
  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 2,
  }).format(amount);
};

function isCategoryRowOwnedByOther(row) {
  const uid = currentUser.value?.id;
  if (uid == null || row?.user_id == null) {
    return false;
  }

  return Number(row.user_id) !== Number(uid);
}

// Lock icon states
const isHardClosed = computed(() => summary.value?.is_hard_closed === true);
const allSoftClosed = computed(() => summary.value?.close_status?.all_soft_closed === true);

// Format allocation (matching CloseoutRules.vue pattern)
function rulePreviewNet(rule) {
  return typeof rule.net_after_advances === 'number'
    ? rule.net_after_advances
    : rule.projected_amount;
}

function rulePreviewAdvanceBefore(rule) {
  return typeof rule.fund_advance_outstanding_before === 'number'
    ? rule.fund_advance_outstanding_before
    : 0;
}

function ruleDestinationFundId(rule) {
  if (rule?.destination_type !== 'fund' || rule?.destination_id == null) {
    return null;
  }

  return Number(rule.destination_id);
}

function ruleHasFundAdvances(rule) {
  const fundId = ruleDestinationFundId(rule);
  if (!fundId) {
    return false;
  }

  const rows = summary.value?.fund_advance_transactions?.[String(fundId)] ?? [];
  return rows.length > 0;
}

function rulePreviewNetClass(amount) {
  if (amount < 0) {
    return 'text-amber-400';
  }
  if (amount > 0) {
    return 'text-green-400';
  }
  return 'text-gray-400';
}

const formatAllocation = (rule) => {
  const remainingLabel = isFamilyPooledCloseout.value ? 'your leftover share' : 'Remaining After Expenses';
  const baseLabel = {
    gross_income: 'Gross Income',
    remaining: remainingLabel,
    surplus: 'Income minus necessary expenses',
    remaining_after_charity: 'Remaining after charity',
  }[rule.allocation_base] || 'Income';

  if (rule.allocation_type === 'percentage') {
    return `${Number(rule.amount).toFixed(0)}% of ${baseLabel}`;
  }

  return `${formatCurrency(rule.amount)} of ${baseLabel}`;
};

// Get destination badge styling
const getDestinationColor = (type) => {
  if (type === 'fund') {
    return 'bg-blue-900 text-blue-300';
  }
  if (type === 'debt') {
    return 'bg-red-900 text-red-300';
  }
  return 'bg-green-900 text-green-300';
};

// Closeout state computations
const isUserSoftClosed = computed(() => {
  if (!summary.value?.close_status?.soft_closes) return false;
  return summary.value.close_status.soft_closes.some(sc => sc.user_id === currentUser.value?.id);
});

const canSoftClose = computed(() => {
  return !isHardClosed.value && !isUserSoftClosed.value;
});

const canUndoSoftClose = computed(() => {
  return !isHardClosed.value && isUserSoftClosed.value;
});

const canHardClose = computed(() => {
  return !isHardClosed.value && allSoftClosed.value && Boolean(currentUser.value?.can_manage_family || currentUser.value?.canManageFamily);
});

const canUndoHardClose = computed(() => {
  return isHardClosed.value && Boolean(currentUser.value?.can_manage_family || currentUser.value?.canManageFamily);
});

// Closeout functions
function requestSoftClose() {
  const singleMember = Number(summary.value?.close_status?.family_user_count ?? 0) === 1;
  if (singleMember && excessAvailableToCarry.value > 0.005) {
    excessSheetAction.value = 'soft';
    excessSheetOpen.value = true;
    return;
  }

  handleSoftClose(false);
}

async function handleSoftClose(carryExcessForward = false) {
  try {
    isClosing.value = true;
    await post('/closeout/soft-close', {
      year: currentYear.value,
      month: currentMonth.value,
      carry_excess_forward: carryExcessForward,
    });
    await loadSummaryForSelectedMonth();
  } catch (err) {
    console.error('Failed to soft close:', err);
  } finally {
    isClosing.value = false;
  }
}

async function handleUndoSoftClose() {
  try {
    isClosing.value = true;
    await post('/closeout/undo-soft-close', { year: currentYear.value, month: currentMonth.value });
    await loadSummaryForSelectedMonth();
  } catch (err) {
    console.error('Failed to undo soft close:', err);
  } finally {
    isClosing.value = false;
  }
}

function requestHardClose() {
  if (excessAvailableToCarry.value > 0.005) {
    excessSheetAction.value = 'hard';
    excessSheetOpen.value = true;
    return;
  }

  handleHardClose(false);
}

async function handleHardClose(carryExcessForward = false) {
  try {
    isClosing.value = true;
    await post('/closeout/hard-close', {
      year: currentYear.value,
      month: currentMonth.value,
      carry_excess_forward: carryExcessForward,
    });
    await loadSummaryForSelectedMonth();
  } catch (err) {
    console.error('Failed to hard close:', err);
  } finally {
    isClosing.value = false;
  }
}

async function confirmExcessChoice(carryExcessForward) {
  excessSheetOpen.value = false;
  if (excessSheetAction.value === 'soft') {
    await handleSoftClose(carryExcessForward);
    return;
  }

  await handleHardClose(carryExcessForward);
}

async function handleUndoHardClose() {
  const confirmed = window.confirm(
    'Are you sure you want to undo this hard close? This will reverse all fund allocations, debt payments, title savings, interest accruals, and split debt consolidations from this closeout. This action cannot be undone automatically.'
  );
  if (!confirmed) return;
  try {
    isClosing.value = true;
    await post('/closeout/undo-hard-close', { year: currentYear.value, month: currentMonth.value });
    await loadSummaryForSelectedMonth();
  } catch (err) {
    console.error('Failed to undo hard close:', err);
  } finally {
    isClosing.value = false;
  }
}

async function handleCompleteTitleSaving(id) {
  try {
    const updated = await post(`/title-savings/${id}/complete`, {});
    if (summary.value?.title_savings) {
      const idx = summary.value.title_savings.findIndex(s => s.id === id);
      if (idx !== -1) {
        summary.value.title_savings[idx] = updated;
      }
    }
  } catch (err) {
    console.error('Failed to complete title saving:', err);
  }
}

async function handleIncompleteTitleSaving(id) {
  try {
    const updated = await del(`/title-savings/${id}/complete`);
    if (summary.value?.title_savings) {
      const idx = summary.value.title_savings.findIndex(s => s.id === id);
      if (idx !== -1) {
        summary.value.title_savings[idx] = updated;
      }
    }
  } catch (err) {
    console.error('Failed to incomplete title saving:', err);
  }
}

const TOP_CATEGORY_ROWS = 4;

const showAllExpenseCategories = ref(false);
const showAllIncomeCategories = ref(false);
const selectedCategory = ref(null);
const necessityModalScope = ref('you');
const isCategoryTransactionsModalOpen = ref(false);
const selectedFundAdvanceRule = ref(null);
const isFundAdvanceTransactionsModalOpen = ref(false);
const splitHistoryModalRows = ref([]);
const splitHistoryModalTitle = ref('');
const splitHistoryModalSource = ref('');
const isSplitHistoryModalOpen = ref(false);

function sortCategoriesByTotalDesc(rows) {
  return [...rows].sort((a, b) => Number(b.total) - Number(a.total));
}

const isFamilyExpenseView = computed(() => Boolean(currentUser.value?.view_family_expenses));

function categoryMergeKey(cat) {
  return `${cat.type}_${cat.category_id ?? 'null'}`;
}

function mergeYouAndFamilyCategories(youRows, familyRows) {
  const map = new Map();

  youRows.forEach((row) => {
    map.set(categoryMergeKey(row), {
      ...row,
      you_total: Number(row.total || 0),
      family_total: 0,
    });
  });

  familyRows.forEach((row) => {
    const key = categoryMergeKey(row);
    if (map.has(key)) {
      map.get(key).family_total = Number(row.total || 0);
    } else {
      map.set(key, {
        ...row,
        you_total: 0,
        family_total: Number(row.total || 0),
      });
    }
  });

  return [...map.values()].sort((a, b) => Number(b.family_total) - Number(a.family_total) || Number(b.you_total) - Number(a.you_total));
}

const sortedExpenseCategories = computed(() => {
  const youRows = (summary.value?.category_totals || []).filter(cat => cat.type === 'expense');
  if (!isFamilyExpenseView.value) {
    return sortCategoriesByTotalDesc(youRows);
  }

  const familyRows = (summary.value?.family_category_totals || []).filter(cat => cat.type === 'expense');
  return mergeYouAndFamilyCategories(youRows, familyRows);
});

const sortedIncomeCategories = computed(() => {
  const youRows = (summary.value?.category_totals || []).filter(cat => cat.type === 'income');
  if (!isFamilyExpenseView.value) {
    return sortCategoriesByTotalDesc(youRows);
  }

  const familyRows = (summary.value?.family_category_totals || []).filter(cat => cat.type === 'income');
  return mergeYouAndFamilyCategories(youRows, familyRows);
});

const displayedExpenseCategories = computed(() => {
  const list = sortedExpenseCategories.value;
  if (showAllExpenseCategories.value || list.length <= TOP_CATEGORY_ROWS) {
    return list;
  }
  return list.slice(0, TOP_CATEGORY_ROWS);
});

const displayedIncomeCategories = computed(() => {
  const list = sortedIncomeCategories.value;
  if (showAllIncomeCategories.value || list.length <= TOP_CATEGORY_ROWS) {
    return list;
  }
  return list.slice(0, TOP_CATEGORY_ROWS);
});

const hiddenExpenseCategoryCount = computed(() => {
  const n = sortedExpenseCategories.value.length;
  return n > TOP_CATEGORY_ROWS ? n - TOP_CATEGORY_ROWS : 0;
});

const hiddenIncomeCategoryCount = computed(() => {
  const n = sortedIncomeCategories.value.length;
  return n > TOP_CATEGORY_ROWS ? n - TOP_CATEGORY_ROWS : 0;
});

const expenseCategoriesTotal = computed(() =>
  sortedExpenseCategories.value.reduce((sum, cat) => sum + Number(cat.total || 0), 0),
);

const expenseCategoriesYouTotal = computed(() =>
  sortedExpenseCategories.value.reduce((sum, cat) => sum + Number(cat.you_total ?? cat.total ?? 0), 0),
);

const expenseCategoriesFamilyTotal = computed(() =>
  sortedExpenseCategories.value.reduce((sum, cat) => sum + Number(cat.family_total || 0), 0),
);

const incomeCategoriesTotal = computed(() =>
  sortedIncomeCategories.value.reduce((sum, cat) => sum + Number(cat.total || 0), 0),
);

const incomeCategoriesYouTotal = computed(() =>
  sortedIncomeCategories.value.reduce((sum, cat) => sum + Number(cat.you_total ?? cat.total ?? 0), 0),
);

const incomeCategoriesFamilyTotal = computed(() =>
  sortedIncomeCategories.value.reduce((sum, cat) => sum + Number(cat.family_total || 0), 0),
);

const fundMovementGroups = computed(() => {
  return summary.value?.fund_movements?.by_fund || [];
});

const debtRepaymentsReceived = computed(() => summary.value?.debt_repayments?.received ?? []);

const debtRepaymentsPaid = computed(() => {
  const paid = summary.value?.debt_repayments?.paid ?? [];
  if (!isFamilyExpenseView.value) {
    return paid;
  }

  return paid.filter((row) => !row.is_family_debt);
});

const familyDebtPaid = computed(() =>
  isFamilyExpenseView.value ? (summary.value?.debt_repayments?.family_debt_paid ?? []) : [],
);

const hasDebtRepayments = computed(() =>
  debtRepaymentsReceived.value.length > 0
  || debtRepaymentsPaid.value.length > 0
  || familyDebtPaid.value.length > 0,
);

const titleSavings = computed(() => summary.value?.title_savings ?? []);

const rulePreviewBasis = computed(() => summary.value?.rule_preview?.basis ?? null);

const remainingAfterExpenses = computed(() => Number(rulePreviewBasis.value?.remaining_after_expenses ?? 0));

const isNegativeRemainingAfterExpenses = computed(() => {
  if (!summary.value?.rule_preview?.basis) {
    return false;
  }
  return remainingAfterExpenses.value < -0.005;
});

const classicUnfundedExpenses = computed(() => Number(
  rulePreviewBasis.value?.non_advance_expenses ?? rulePreviewBasis.value?.total_expenses ?? 0,
));
const classicGrossTakenFromPool = computed(() => Number(
  rulePreviewBasis.value?.gross_taken_from_pool ?? rulePreviewBasis.value?.gross_allocations_total ?? 0,
));
const showClassicGrossTaken = computed(() => classicGrossTakenFromPool.value > 0.005);
const expenseCloseoutBasisLines = computed(() => summary.value?.rule_preview?.expense_closeout_basis?.lines ?? []);
const closeoutPreview = computed(() => summary.value?.closeout_preview ?? null);

const isFamilyPooledCloseout = computed(() => closeoutModeIsFamilyPooled(closeoutPreview.value?.mode));
const showNecessityDualAmounts = computed(() => isFamilyPooledCloseout.value || isFamilyExpenseView.value);
const familyCloseout = computed(() => closeoutPreview.value?.family ?? null);
const familyCharityNecessities = computed(() => Number(
  familyCloseout.value?.basis?.non_advance_necessary_expenses
  ?? familyCloseout.value?.basis?.necessary_expenses
  ?? 0,
));
const familyCharityNonNecessities = computed(() => Number(familyCloseout.value?.basis?.non_necessity_expenses ?? 0));
const hasFamilyCharityNonNecessities = computed(() => familyCharityNonNecessities.value > 0.005);
const leftoverSplitMembers = computed(() => familyCloseout.value?.leftover_split?.members ?? []);
const isReconstructedCloseout = computed(() => closeoutPreview.value?.source === 'reconstructed');
const hasViewerIncome = computed(() => Number(summary.value?.rule_preview?.basis?.gross_income ?? 0) > 0);
const hasFamilyCloseoutIncome = computed(() => Number(familyCloseout.value?.basis?.earned_income ?? 0) > 0);
const classicShortfallBroughtForward = computed(() => Number(rulePreviewBasis.value?.shortfall_brought_forward ?? 0));
const classicShortfallCarriedForward = computed(() => Number(rulePreviewBasis.value?.shortfall_carried_forward ?? 0));
const classicExcessBroughtForward = computed(() => Number(rulePreviewBasis.value?.excess_brought_forward ?? 0));
const classicExcessCarriedForward = computed(() => Number(rulePreviewBasis.value?.excess_carried_forward ?? 0));
const excessAvailableToCarry = computed(() => Number(closeoutPreview.value?.excess?.available ?? 0));
const familyExcessBroughtForward = computed(() => Number(familyCloseout.value?.basis?.excess_brought_forward ?? 0));
const familyExcessCarriedForward = computed(() => Number(familyCloseout.value?.basis?.excess_carried_forward ?? 0));
const showClassicNoIncome = computed(() =>
  !isFamilyPooledCloseout.value
  && !hasViewerIncome.value
  && classicShortfallBroughtForward.value <= 0.005
  && classicShortfallCarriedForward.value <= 0.005
  && classicExcessBroughtForward.value <= 0.005,
);

const expenseBasisExclusions = computed(() => Number(
  rulePreviewBasis.value?.expense_basis_exclusions ?? rulePreviewBasis.value?.non_necessity_expenses ?? 0,
));
const hasExpenseBasisExclusions = computed(
  () => !isFamilyPooledCloseout.value && expenseBasisExclusions.value > 0.005,
);

function categoryTransactionsKey(category) {
  const categoryIdKey = category?.category_id === null || category?.category_id === undefined
    ? 'null'
    : String(category.category_id);

  return `${category?.type}_${categoryIdKey}`;
}

function expenseTransactionsFromMap(map) {
  if (!map || typeof map !== 'object') {
    return [];
  }

  return Object.entries(map)
    .filter(([key]) => key.startsWith('expense_'))
    .flatMap(([, rows]) => (Array.isArray(rows) ? rows : []));
}

function sumNecessityTransactions(rows, isNecessity) {
  return rows.reduce((sum, row) => {
    if ((row?.is_necessity !== false) !== isNecessity) {
      return sum;
    }

    return sum + Number(row?.amount || 0);
  }, 0);
}

const personalExpenseTransactions = computed(() =>
  expenseTransactionsFromMap(summary.value?.category_transactions),
);

const familyExpenseTransactions = computed(() =>
  expenseTransactionsFromMap(summary.value?.family_category_transactions),
);

const necessityYouTotal = computed(() => sumNecessityTransactions(personalExpenseTransactions.value, true));
const nonNecessityYouTotal = computed(() => sumNecessityTransactions(personalExpenseTransactions.value, false));
const necessityFamilyTotal = computed(() => sumNecessityTransactions(familyExpenseTransactions.value, true));
const nonNecessityFamilyTotal = computed(() => sumNecessityTransactions(familyExpenseTransactions.value, false));

function openCategoryTransactions(category) {
  necessityModalScope.value = 'you';
  selectedCategory.value = category;
  isCategoryTransactionsModalOpen.value = true;
}

function openNecessityTransactions(isNecessity) {
  necessityModalScope.value = 'you';
  selectedCategory.value = {
    type: 'expense',
    category_name: isNecessity ? 'Necessities' : 'Non-necessities',
    necessity_bucket: isNecessity ? 'necessity' : 'non_necessity',
  };
  isCategoryTransactionsModalOpen.value = true;
}

function closeCategoryTransactionsModal() {
  isCategoryTransactionsModalOpen.value = false;
  necessityModalScope.value = 'you';
}

function openFundAdvanceTransactions(rule) {
  if (!ruleHasFundAdvances(rule)) {
    return;
  }

  selectedFundAdvanceRule.value = rule;
  isFundAdvanceTransactionsModalOpen.value = true;
}

function closeFundAdvanceTransactionsModal() {
  isFundAdvanceTransactionsModalOpen.value = false;
  selectedFundAdvanceRule.value = null;
}

function openSplitHistoryModal(balance, source) {
  const isFromYou = source === 'from_you_created';
  const rows = isFromYou
    ? (balance?.from_you_created_transactions ?? [])
    : (balance?.from_them_created_transactions ?? []);

  splitHistoryModalRows.value = Array.isArray(rows) ? rows : [];
  splitHistoryModalTitle.value = isFromYou
    ? `From your split transactions with ${balance?.user_name ?? 'member'}`
    : `From ${balance?.user_name ?? 'member'} split transactions`;
  splitHistoryModalSource.value = source;
  isSplitHistoryModalOpen.value = true;
}

function closeSplitHistoryModal() {
  isSplitHistoryModalOpen.value = false;
  splitHistoryModalRows.value = [];
  splitHistoryModalTitle.value = '';
  splitHistoryModalSource.value = '';
}

function splitSourceSign(source) {
  return source === 'from_them_created' ? -1 : 1;
}

function splitSourceSignedAmount(balance, source) {
  const rawAmount = Number(balance?.[`${source}_amount`] || 0);
  return splitSourceSign(source) * rawAmount;
}

function splitSourceAmountClass(balance, source) {
  const signedAmount = splitSourceSignedAmount(balance, source);
  if (signedAmount > 0.005) {
    return 'text-green-400';
  }
  if (signedAmount < -0.005) {
    return 'text-red-400';
  }
  return 'text-gray-200';
}

function splitHistorySignedAmount(row) {
  return splitSourceSign(splitHistoryModalSource.value) * Number(row?.balance_amount || 0);
}

function splitHistoryAmountClass(row) {
  const signedAmount = splitHistorySignedAmount(row);
  if (signedAmount > 0.005) {
    return 'text-green-400';
  }
  if (signedAmount < -0.005) {
    return 'text-red-400';
  }
  return 'text-gray-200';
}

const splitHistoryGroups = computed(() => {
  if (!Array.isArray(splitHistoryModalRows.value) || splitHistoryModalRows.value.length === 0) {
    return [];
  }

  const grouped = new Map();

  splitHistoryModalRows.value.forEach((row) => {
    const categoryName = row?.category_name || 'Uncategorized';
    const categoryIcon = row?.category_icon || null;
    const key = `${categoryName}::${categoryIcon || ''}`;
    if (!grouped.has(key)) {
      grouped.set(key, {
        category_name: categoryName,
        category_icon: categoryIcon,
        rows: [],
      });
    }
    grouped.get(key).rows.push(row);
  });

  const sign = splitSourceSign(splitHistoryModalSource.value);

  return [...grouped.values()]
    .map(group => {
      const total = group.rows.reduce((sum, row) => sum + sign * Number(row?.balance_amount || 0), 0);
      return {
        ...group,
        total,
        rows: [...group.rows].sort((a, b) => String(a.transaction_date).localeCompare(String(b.transaction_date))),
      };
    })
    .sort((a, b) => String(a.category_name).localeCompare(String(b.category_name), undefined, { sensitivity: 'base' }));
});

const selectedCategoryTransactions = computed(() => {
  if (!selectedCategory.value) {
    return [];
  }

  if (selectedCategory.value.necessity_bucket) {
    const wantNecessity = selectedCategory.value.necessity_bucket === 'necessity';
    const useFamily = showNecessityDualAmounts.value && necessityModalScope.value === 'family';
    const source = useFamily ? familyExpenseTransactions.value : personalExpenseTransactions.value;

    return source
      .filter((row) => (row?.is_necessity !== false) === wantNecessity)
      .sort((a, b) => String(a.transaction_date).localeCompare(String(b.transaction_date)) || Number(a.id) - Number(b.id));
  }

  const key = categoryTransactionsKey(selectedCategory.value);
  if (isFamilyExpenseView.value) {
    return summary.value?.family_category_transactions?.[key] ?? [];
  }
  return summary.value?.category_transactions?.[key] ?? [];
});

const selectedCategoryTransactionsTotal = computed(() =>
  selectedCategoryTransactions.value.reduce((sum, row) => sum + Number(row.amount || 0), 0),
);

const selectedFundAdvanceTransactions = computed(() => {
  const fundId = ruleDestinationFundId(selectedFundAdvanceRule.value);
  if (!fundId) {
    return [];
  }

  return summary.value?.fund_advance_transactions?.[String(fundId)] ?? [];
});

const selectedFundAdvanceTransactionsTotal = computed(() =>
  selectedFundAdvanceTransactions.value.reduce((sum, row) => sum + Number(row.amount || 0), 0),
);

function movementTypeLabel(type) {
  const labels = {
    allocation: 'Allocation',
    closeout_allocation: 'Closeout Allocation',
    borrow: 'Borrow',
    repayment: 'Repayment',
    initial_value: 'Initial Value Set At',
    advance_settlement: 'Advance Settlement',
    manual_override: 'Manual Override',
  };
  return labels[type] || type;
}
</script>

<template>
  <div class="pb-32">
    <!-- Header -->
    <div class="sticky top-0 pt-safe bg-gray-900 border-b border-gray-800 px-4 py-3 z-10 flex items-center justify-between">
      <div class="flex items-center gap-3">
        <button
          @click="router.back()"
          class="p-1 hover:bg-gray-800 rounded-lg transition-colors"
          title="Go back"
        >
          <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
          </svg>
        </button>
        <h1 class="text-lg font-semibold text-white">{{ monthLabel }}</h1>
      </div>

      <div class="flex items-center gap-2">
        <!-- Closeout Buttons -->
        <button
          v-if="canUndoHardClose"
          type="button"
          @click="handleUndoHardClose"
          :disabled="isClosing"
          class="px-3 py-2 bg-red-700 hover:bg-red-800 text-white text-sm rounded-lg font-medium transition-colors disabled:opacity-50"
          title="Revert this hard close — only available to head of household"
        >
          {{ isClosing ? 'Reverting...' : 'Undo Hard Close' }}
        </button>
        <button
          v-if="canHardClose"
          type="button"
          @click="requestHardClose"
          :disabled="isClosing"
          class="px-3 py-2 bg-green-600 hover:bg-green-700 text-white text-sm rounded-lg font-medium transition-colors disabled:opacity-50"
          title="Hard close month for all family members"
        >
          {{ isClosing ? 'Closing...' : 'Hard Close' }}
        </button>
        <button
          v-else-if="canUndoSoftClose"
          type="button"
          @click="handleUndoSoftClose"
          :disabled="isClosing"
          class="px-3 py-2 bg-gray-700 hover:bg-gray-600 text-gray-200 text-sm rounded-lg font-medium transition-colors disabled:opacity-50"
          title="Reopen your closeout for this month"
        >
          {{ isClosing ? 'Undoing...' : 'Undo' }}
        </button>
        <button
          v-else-if="canSoftClose"
          type="button"
          @click="requestSoftClose"
          :disabled="isClosing"
          class="px-3 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm rounded-lg font-medium transition-colors disabled:opacity-50"
          title="Close out this month for yourself"
        >
          {{ isClosing ? 'Closing...' : 'Close Out' }}
        </button>

        <!-- Lock icon -->
        <svg
          v-if="isHardClosed"
          class="w-5 h-5 text-amber-400"
          title="Month is hard-closed"
          fill="currentColor"
          viewBox="0 0 20 20"
        >
          <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
        </svg>
        <svg
          v-else-if="isUserSoftClosed"
          class="w-5 h-5 text-blue-400"
          title="You have soft-closed this month"
          fill="currentColor"
          viewBox="0 0 20 20"
        >
          <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
        </svg>
        <svg
          v-else
          class="w-5 h-5 text-gray-400"
          title="Month is open"
          fill="none"
          stroke="currentColor"
          viewBox="0 0 24 24"
        >
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.5 10.5V6.75a4.5 4.5 0 119 0v3.75M3.75 21.75h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H3.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
        </svg>
      </div>
    </div>

    <div class="px-4 pt-3">
      <label for="month-summary-month-select" class="block text-xs text-gray-400 mb-1">View month</label>
      <select
        id="month-summary-month-select"
        v-model="selectedMonthFilter"
        @change="handleMonthFilterChange"
        class="w-full bg-gray-800 border border-gray-700 rounded-lg text-white text-sm px-3 py-2 focus:outline-none focus:border-blue-500"
      >
        <option
          v-for="monthOption in quickSelectMonths"
          :key="monthOption.value"
          :value="monthOption.value"
        >
          {{ monthOption.label }}
        </option>
      </select>
    </div>

    <!-- Loading state -->
    <div v-if="loading" class="flex items-center justify-center py-12">
      <div class="flex flex-col items-center gap-2">
        <div class="w-6 h-6 border-2 border-gray-600 border-t-blue-400 rounded-full animate-spin" />
        <p class="text-xs text-gray-500">Loading summary...</p>
      </div>
    </div>

    <!-- Error state -->
    <div v-else-if="error" class="px-4 mt-6">
      <div class="bg-red-900/20 border border-red-800 rounded-lg px-4 py-3">
        <p class="text-sm text-red-300">{{ error }}</p>
      </div>
    </div>

    <!-- Content -->
    <div v-else-if="summary">
      <!-- Section 1a: Expenses (viewer-scoped; split rows use your share) -->
      <div class="px-4 mt-6">
        <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wide mb-2">Your Expenses</h2>
        <p class="text-xs text-gray-500 mb-3">
          Debt repayments you pay use the transaction’s category when set; otherwise they appear under
          <span class="text-gray-300">Uncategorized Debt Payments</span>.
          <span v-if="!isFamilyPooledCloseout"> In classic closeout, these totals include remaining-exclusion advances; the breakdown below matches <span class="text-gray-300">Projected closeout → Remaining expenses</span>.</span>
          <span v-else> Family pooled closeout uses household income and expenses in the section below — not this personal category total. Exclude-from-remaining does not apply.</span>
          Hard-close-generated ledger entries (fund transfers, debt payments) are excluded here; they appear in Fund In/Out and Debt Repayments below.
          <span v-if="isFamilyExpenseView" class="block mt-1">Family amounts are the household combined total for each category (splits counted once at the full amount). Payments from one family member to another are not counted as family expenses.</span>
          <span class="block mt-1">Total necessities and total non-necessities are above total expenses. Tap either one to see those transactions.</span>
          <span v-if="showNecessityDualAmounts && !isFamilyExpenseView" class="block mt-1">Those two totals show your share and the family pooled household total.</span>
        </p>

        <div v-if="sortedExpenseCategories.length === 0" class="text-sm text-gray-500">
          {{ isFamilyExpenseView ? 'No expenses for the family this month' : 'No expenses for you this month' }}
        </div>

        <div v-else class="space-y-2">
          <button
            v-for="cat in displayedExpenseCategories"
            :key="`${cat.type}-${cat.category_id}`"
            type="button"
            class="w-full text-left flex items-center justify-between px-3 py-2 bg-gray-800 rounded-lg border border-gray-700 hover:bg-gray-700 transition-colors min-h-11"
            @click="openCategoryTransactions(cat)"
          >
            <div class="flex items-center gap-2 min-w-0">
              <span v-if="cat.category_icon" class="text-sm shrink-0">
                {{ cat.category_icon }}
              </span>
              <span class="text-sm text-gray-300 truncate">{{ cat.category_name }}</span>
            </div>
            <span v-if="isFamilyExpenseView" class="text-right shrink-0">
              <span class="block text-sm font-medium text-red-400 tabular-nums">You −{{ formatCurrency(cat.you_total) }}</span>
              <span class="block text-[10px] text-gray-500 tabular-nums">Family −{{ formatCurrency(cat.family_total) }}</span>
            </span>
            <span v-else class="text-sm font-medium shrink-0 text-red-400">
              −{{ formatCurrency(cat.total) }}
            </span>
          </button>

          <button
            v-if="hiddenExpenseCategoryCount > 0"
            type="button"
            class="w-full min-h-11 py-2.5 px-3 text-sm font-medium text-blue-300 bg-gray-800/80 hover:bg-gray-800 border border-gray-700 rounded-lg transition-colors"
            @click="showAllExpenseCategories = !showAllExpenseCategories"
          >
            {{ showAllExpenseCategories ? 'Show top categories only' : `Show ${hiddenExpenseCategoryCount} more` }}
          </button>

          <button
            type="button"
            class="w-full text-left flex items-center justify-between gap-3 px-3 py-2.5 bg-gray-900/80 rounded-lg border border-gray-600 hover:bg-gray-800 transition-colors min-h-11"
            @click="openNecessityTransactions(true)"
          >
            <span class="text-sm font-semibold text-gray-200">Total necessities</span>
            <span v-if="showNecessityDualAmounts" class="text-right shrink-0">
              <span class="block text-sm font-semibold text-red-400 tabular-nums">You −{{ formatCurrency(necessityYouTotal) }}</span>
              <span class="block text-[10px] text-gray-400 tabular-nums">Family −{{ formatCurrency(necessityFamilyTotal) }}</span>
            </span>
            <span v-else class="text-sm font-semibold shrink-0 text-red-400 tabular-nums">
              −{{ formatCurrency(necessityYouTotal) }}
            </span>
          </button>

          <button
            type="button"
            class="w-full text-left flex items-center justify-between gap-3 px-3 py-2.5 bg-gray-900/80 rounded-lg border border-gray-600 hover:bg-gray-800 transition-colors min-h-11"
            @click="openNecessityTransactions(false)"
          >
            <span class="text-sm font-semibold text-gray-200">Total non-necessities</span>
            <span v-if="showNecessityDualAmounts" class="text-right shrink-0">
              <span class="block text-sm font-semibold text-violet-300 tabular-nums">You −{{ formatCurrency(nonNecessityYouTotal) }}</span>
              <span class="block text-[10px] text-gray-400 tabular-nums">Family −{{ formatCurrency(nonNecessityFamilyTotal) }}</span>
            </span>
            <span v-else class="text-sm font-semibold shrink-0 text-violet-300 tabular-nums">
              −{{ formatCurrency(nonNecessityYouTotal) }}
            </span>
          </button>

          <div
            class="flex items-center justify-between gap-3 px-3 py-2.5 bg-gray-900/80 rounded-lg border border-gray-600"
          >
            <span class="text-sm font-semibold text-gray-200">Total expenses</span>
            <span v-if="isFamilyExpenseView" class="text-right shrink-0">
              <span class="block text-sm font-semibold text-red-400 tabular-nums">You −{{ formatCurrency(expenseCategoriesYouTotal) }}</span>
              <span class="block text-[10px] text-gray-400 tabular-nums">Family −{{ formatCurrency(expenseCategoriesFamilyTotal) }}</span>
            </span>
            <span v-else class="text-sm font-semibold shrink-0 text-red-400 tabular-nums">
              −{{ formatCurrency(expenseCategoriesTotal) }}
            </span>
          </div>
          <template v-if="hasExpenseBasisExclusions">
            <div class="flex items-center justify-between gap-3 px-3 py-2 bg-gray-900/50 rounded-lg border border-gray-700">
              <span class="text-sm text-gray-300">Remaining expenses</span>
              <span class="text-sm font-medium shrink-0 text-red-400 tabular-nums">
                −{{ formatCurrency(expenseCategoriesYouTotal - expenseBasisExclusions) }}
              </span>
            </div>
            <div class="flex items-center justify-between gap-3 px-3 py-2 bg-gray-900/50 rounded-lg border border-gray-700">
              <span class="text-sm text-gray-300">Excluded from remaining</span>
              <span class="text-sm font-medium shrink-0 text-amber-400 tabular-nums">
                −{{ formatCurrency(expenseBasisExclusions) }}
              </span>
            </div>
          </template>
        </div>
      </div>

      <!-- Section 1b: Income -->
      <div class="px-4 mt-6">
        <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wide mb-2">Your Income</h2>
        <p class="text-xs text-gray-500 mb-3">
          Category totals exclude repayments received on tracked debts (shown under <span class="text-gray-300">Debt repayments</span>)
          and fund borrow withdrawals (shown under <span class="text-gray-300">Fund In/Out</span>). Both are excluded from <span class="text-gray-300">Gross Income</span> when closeout rules run.
          <span v-if="isFamilyExpenseView" class="block mt-1">Family amounts are the household combined total for each category.</span>
        </p>

        <div v-if="sortedIncomeCategories.length === 0" class="text-sm text-gray-500">
          {{ isFamilyExpenseView ? 'No income for the family this month' : 'No income for you this month' }}
        </div>

        <div v-else class="space-y-2">
          <button
            v-for="cat in displayedIncomeCategories"
            :key="`${cat.type}-${cat.category_id}`"
            type="button"
            class="w-full text-left flex items-center justify-between px-3 py-2 bg-gray-800 rounded-lg border border-gray-700 hover:bg-gray-700 transition-colors min-h-11"
            @click="openCategoryTransactions(cat)"
          >
            <div class="flex items-center gap-2 min-w-0">
              <span v-if="cat.category_icon" class="text-sm shrink-0">
                {{ cat.category_icon }}
              </span>
              <span class="text-sm text-gray-300 truncate">{{ cat.category_name }}</span>
            </div>
            <span v-if="isFamilyExpenseView" class="text-right shrink-0">
              <span class="block text-sm font-medium text-green-400 tabular-nums">You +{{ formatCurrency(cat.you_total) }}</span>
              <span class="block text-[10px] text-gray-500 tabular-nums">Family +{{ formatCurrency(cat.family_total) }}</span>
            </span>
            <span v-else class="text-sm font-medium shrink-0 text-green-400">
              +{{ formatCurrency(cat.total) }}
            </span>
          </button>

          <button
            v-if="hiddenIncomeCategoryCount > 0"
            type="button"
            class="w-full min-h-11 py-2.5 px-3 text-sm font-medium text-blue-300 bg-gray-800/80 hover:bg-gray-800 border border-gray-700 rounded-lg transition-colors"
            @click="showAllIncomeCategories = !showAllIncomeCategories"
          >
            {{ showAllIncomeCategories ? 'Show top categories only' : `Show ${hiddenIncomeCategoryCount} more` }}
          </button>

          <div
            class="flex items-center justify-between gap-3 px-3 py-2.5 bg-gray-900/80 rounded-lg border border-gray-600"
          >
            <span class="text-sm font-semibold text-gray-200">Total income</span>
            <span v-if="isFamilyExpenseView" class="text-right shrink-0">
              <span class="block text-sm font-semibold text-green-400 tabular-nums">You +{{ formatCurrency(incomeCategoriesYouTotal) }}</span>
              <span class="block text-[10px] text-gray-400 tabular-nums">Family +{{ formatCurrency(incomeCategoriesFamilyTotal) }}</span>
            </span>
            <span v-else class="text-sm font-semibold shrink-0 text-green-400 tabular-nums">
              +{{ formatCurrency(incomeCategoriesTotal) }}
            </span>
          </div>
        </div>
      </div>

      <!-- Split IOUs from shared expenses this month only (omit users with zero net after netting) -->
      <div v-if="summary.member_balances.length > 0" class="px-4 mt-6">
        <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wide mb-2">Split balances (this month)</h2>
        <p class="text-xs text-gray-500 mb-3">
          From shared expense transactions dated this month (including split debt repayments, excluding closeout-generated ledger lines). Only members with a non-zero net for you appear.
        </p>

        <div class="space-y-2">
          <div
            v-for="balance in summary.member_balances"
            :key="balance.user_id"
            class="px-3 py-2 bg-gray-800 rounded-lg border border-gray-700 space-y-2"
          >
            <div class="flex items-center justify-between gap-2">
              <span class="text-sm text-gray-300 min-w-0 pr-2">
                <span v-if="balance.direction === 'they_owe_you'">
                  {{ balance.user_name }} owes you
                </span>
                <span v-else>
                  You owe {{ balance.user_name }}
                </span>
              </span>
              <span
                :class="balance.direction === 'they_owe_you' ? 'text-green-400' : 'text-red-400'"
                class="text-sm font-medium shrink-0 tabular-nums"
              >
                {{ formatCurrency(balance.net_amount) }}
              </span>
            </div>

            <div class="space-y-1.5 border-t border-gray-700/70 pt-2">
              <div class="flex items-center justify-between gap-2">
                <span class="text-xs text-gray-400 min-w-0 pr-2">
                  From your created split transactions
                </span>
                <div class="flex items-center gap-2 shrink-0">
                  <span class="text-xs font-medium text-gray-200 tabular-nums">
                    <span :class="splitSourceAmountClass(balance, 'from_you_created')">
                      {{ splitSourceSignedAmount(balance, 'from_you_created') > 0.005 ? '+' : '' }}{{ formatCurrency(splitSourceSignedAmount(balance, 'from_you_created')) }}
                    </span>
                  </span>
                  <button
                    type="button"
                    class="px-2 py-1 text-[11px] rounded bg-gray-700 hover:bg-gray-600 text-gray-200 transition-colors"
                    @click="openSplitHistoryModal(balance, 'from_you_created')"
                  >
                    History
                  </button>
                </div>
              </div>

              <div class="flex items-center justify-between gap-2">
                <span class="text-xs text-gray-400 min-w-0 pr-2">
                  From {{ balance.user_name }} created split transactions
                </span>
                <div class="flex items-center gap-2 shrink-0">
                  <span class="text-xs font-medium text-gray-200 tabular-nums">
                    <span :class="splitSourceAmountClass(balance, 'from_them_created')">
                      {{ splitSourceSignedAmount(balance, 'from_them_created') > 0.005 ? '+' : '' }}{{ formatCurrency(splitSourceSignedAmount(balance, 'from_them_created')) }}
                    </span>
                  </span>
                  <button
                    type="button"
                    class="px-2 py-1 text-[11px] rounded bg-gray-700 hover:bg-gray-600 text-gray-200 transition-colors"
                    @click="openSplitHistoryModal(balance, 'from_them_created')"
                  >
                    History
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Section 1c: Debt repayments -->
      <div class="px-4 mt-6">
        <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wide mb-2">Debt repayments</h2>
        <p class="text-xs text-gray-500 mb-3">
          Tracked repayments linked to debts. Creditor inbound rows do not trigger fund allocations or gross-income-based rules at hard close.
        </p>

        <div
          v-if="!hasDebtRepayments"
          class="text-sm text-gray-500"
        >
          No debt repayments this month
        </div>

        <div v-else class="space-y-4">
          <div v-if="debtRepaymentsReceived.length">
            <h3 class="text-xs font-medium text-sky-400 mb-2">Received (toward debts owed to you)</h3>
            <div class="space-y-2">
              <div
                v-for="row in debtRepaymentsReceived"
                :key="'dr-r-' + row.id"
                class="flex items-center justify-between gap-2 rounded-lg border border-sky-800/55 bg-gray-800 px-3 py-2"
              >
                <div class="min-w-0 flex-1">
                  <p class="text-[11px] text-gray-500">{{ row.transaction_date }}</p>
                  <p class="text-sm text-gray-200 truncate">
                    From {{ row.counterparty_label || 'debtor' }}
                  </p>
                  <p v-if="row.description" class="text-xs text-gray-400 truncate mt-0.5">{{ row.description }}</p>
                </div>
                <span class="text-sm font-semibold text-sky-400 shrink-0 tabular-nums">+{{ formatCurrency(row.amount) }}</span>
              </div>
            </div>
          </div>

          <div v-if="familyDebtPaid.length">
            <h3 class="text-xs font-medium text-amber-300/90 mb-2">Paid (toward family debts)</h3>
            <div class="space-y-2">
              <div
                v-for="row in familyDebtPaid"
                :key="'dr-fd-' + row.debt_id"
                class="flex items-center justify-between gap-2 rounded-lg border border-amber-900/45 bg-gray-800 px-3 py-2"
              >
                <div class="min-w-0 flex-1">
                  <p class="text-sm text-gray-200 truncate">
                    Toward {{ row.counterparty_label || 'creditor' }}
                  </p>
                </div>
                <span class="text-right shrink-0">
                  <span class="block text-sm font-semibold text-amber-300 tabular-nums">You −{{ formatCurrency(row.you_amount) }}</span>
                  <span class="block text-[10px] text-gray-400 tabular-nums">Family −{{ formatCurrency(row.family_amount) }}</span>
                </span>
              </div>
            </div>
          </div>

          <div v-if="debtRepaymentsPaid.length">
            <h3 class="text-xs font-medium text-amber-300/90 mb-2">Paid (toward your debts)</h3>
            <div class="space-y-2">
              <div
                v-for="row in debtRepaymentsPaid"
                :key="'dr-p-' + row.id"
                class="flex items-center justify-between gap-2 rounded-lg border border-amber-900/45 bg-gray-800 px-3 py-2"
              >
                <div class="min-w-0 flex-1">
                  <p class="text-[11px] text-gray-500">{{ row.transaction_date }}</p>
                  <p class="text-sm text-gray-200 truncate">
                    Toward {{ row.counterparty_label || 'creditor' }}
                  </p>
                  <p v-if="row.description" class="text-xs text-gray-400 truncate mt-0.5">{{ row.description }}</p>
                </div>
                <span class="text-sm font-semibold text-amber-300 shrink-0 tabular-nums">-{{ formatCurrency(row.amount) }}</span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Section 2: Fund In/Out -->
      <div class="px-4 mt-6">
        <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wide mb-3">Fund In/Out</h2>

        <div v-if="fundMovementGroups.length === 0" class="text-sm text-gray-500">
          No fund movement activity in this month.
        </div>

        <template v-else>
          <div class="px-3 py-2 mb-4 text-xs text-gray-400 bg-gray-800 rounded-lg">
            In: <span class="text-green-400">{{ formatCurrency(summary.fund_movements.totals.in) }}</span>
            | Out: <span class="text-amber-400">{{ formatCurrency(summary.fund_movements.totals.out) }}</span>
            | Net:
            <span :class="summary.fund_movements.totals.net >= 0 ? 'text-green-400' : 'text-amber-400'">
              {{ summary.fund_movements.totals.net >= 0 ? '+' : '' }}{{ formatCurrency(summary.fund_movements.totals.net) }}
            </span>
          </div>

          <div class="space-y-3">
            <div
              v-for="fundGroup in fundMovementGroups"
              :key="fundGroup.fund_id"
              class="bg-gray-800 rounded-xl p-3 border border-gray-700"
            >
              <div class="flex items-center justify-between gap-2 mb-2">
                <div class="min-w-0">
                  <p class="text-sm font-medium text-gray-200 truncate">{{ fundGroup.fund_name }}</p>
                  <p class="text-xs text-gray-500">{{ fundGroup.fund_scope === 'family' ? 'Family fund' : 'Personal fund' }}</p>
                </div>
                <span :class="fundGroup.totals.net >= 0 ? 'text-green-400' : 'text-amber-400'" class="text-sm font-semibold">
                  {{ fundGroup.totals.net >= 0 ? '+' : '' }}{{ formatCurrency(fundGroup.totals.net) }}
                </span>
              </div>

              <div class="space-y-1.5">
                <div
                  v-for="movement in fundGroup.movements"
                  :key="movement.id"
                  class="flex items-center justify-between gap-3 rounded-lg border border-gray-700 bg-gray-900/50 px-2.5 py-2"
                >
                  <div class="min-w-0">
                    <p class="text-xs text-gray-200 truncate">{{ movementTypeLabel(movement.type) }}</p>
                    <p v-if="movement.description" class="text-[11px] text-gray-500 truncate">{{ movement.description }}</p>
                  </div>
                  <span :class="movement.direction === 'out' ? 'text-amber-400' : 'text-green-400'" class="text-xs font-semibold shrink-0">
                    {{ movement.direction === 'out' ? '−' : '+' }}{{ formatCurrency(movement.amount) }}
                  </span>
                </div>
              </div>
            </div>
          </div>
        </template>
      </div>

      <!-- Section 4: Closeout Rules Preview -->
      <div class="px-4 mt-6">
        <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wide mb-3">
          {{ isHardClosed ? 'Closeout Results' : 'Projected Closeout' }}
        </h2>

        <p
          v-if="isReconstructedCloseout"
          class="mb-4 rounded-lg border border-gray-700 bg-gray-800/60 px-3 py-2 text-xs text-gray-400 leading-relaxed"
        >
          This month was closed before settings were snapshotted. Amounts below come from saved fund
          movements, debt payments, and title savings — not from today’s rules.
        </p>

        <div v-if="showClassicNoIncome" class="text-sm text-gray-500 mb-4">
          No income recorded — closeout rules will not run.
        </div>

        <div
          v-else-if="isFamilyPooledCloseout && !hasFamilyCloseoutIncome && leftoverSplitMembers.length === 0 && (familyCloseout?.surplus_rules?.length ?? 0) === 0"
          class="text-sm text-gray-500 mb-4"
        >
          No family income recorded — family closeout rules will not run.
        </div>

        <template v-if="isFamilyPooledCloseout && familyCloseout">
          <div class="px-3 py-2 mb-4 text-xs text-gray-400 bg-gray-800 rounded-lg space-y-1.5">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Family pooled</p>
            <div>Family income: <span class="text-gray-200 tabular-nums">{{ formatCurrency(familyCloseout.basis.earned_income) }}</span></div>
            <div>Necessary expenses: <span class="text-gray-200 tabular-nums">{{ formatCurrency(familyCharityNecessities) }}</span></div>
            <div v-if="hasFamilyCharityNonNecessities">
              Not necessities: <span class="text-violet-300 tabular-nums">{{ formatCurrency(familyCharityNonNecessities) }}</span>
            </div>
            <div>All expenses: <span class="text-gray-200 tabular-nums">{{ formatCurrency(familyCloseout.basis.all_expenses) }}</span></div>
            <div v-if="Number(familyCloseout.basis.advances || 0) > 0.005">
              Advances covered by funds: <span class="text-gray-200 tabular-nums">{{ formatCurrency(familyCloseout.basis.advances) }}</span>
            </div>
            <div v-if="Number(familyCloseout.basis.shortfall_brought_forward || 0) > 0.005">
              Shortfall brought forward: <span class="text-amber-300 tabular-nums">{{ formatCurrency(familyCloseout.basis.shortfall_brought_forward) }}</span>
            </div>
            <div v-if="familyExcessBroughtForward > 0.005">
              Excess from last month: <span class="text-sky-300 tabular-nums">{{ formatCurrency(familyExcessBroughtForward) }}</span>
            </div>
            <div>Charity base: <span class="text-gray-200 tabular-nums">{{ formatCurrency(familyCloseout.basis.charity_base) }}</span> <span class="text-gray-600">(income − necessities − shortfall brought forward)</span></div>
            <div>Surplus allocated: <span class="text-gray-200 tabular-nums">{{ formatCurrency(familyCloseout.basis.surplus_allocations_total) }}</span></div>
            <div>Remaining after charity: <span class="tabular-nums font-medium" :class="familyCloseout.basis.remaining_after_charity < 0 ? 'text-amber-300' : 'text-gray-200'">{{ formatCurrency(familyCloseout.basis.remaining_after_charity) }}</span> <span class="text-gray-600">(income − non-advance expenses − shortfall brought forward − surplus + excess from last month)</span></div>
            <div>After-charity allocated: <span class="text-gray-200 tabular-nums">{{ formatCurrency(familyCloseout.basis.remaining_allocations_total) }}</span></div>
            <div>Leftover to split: <span class="text-gray-200 tabular-nums">{{ formatCurrency(familyCloseout.basis.leftover) }}</span></div>
            <div v-if="Number(familyCloseout.basis.shortfall_carried_forward || 0) > 0.005">
              Shortfall carried to next month: <span class="text-amber-300 tabular-nums font-medium">{{ formatCurrency(familyCloseout.basis.shortfall_carried_forward) }}</span>
            </div>
            <div v-if="familyExcessCarriedForward > 0.005">
              Excess passed to next month: <span class="text-sky-300 tabular-nums font-medium">{{ formatCurrency(familyExcessCarriedForward) }}</span>
            </div>
            <p v-if="!isHardClosed && excessAvailableToCarry > 0.005" class="text-gray-500 leading-relaxed">
              Hard close can apply your closeout rules to the remaining after charity, or pass that amount to next month.
            </p>
          </div>

          <div v-if="familyCloseout.surplus_rules?.length" class="mb-4 space-y-2">
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">Family surplus rules</p>
            <div
              v-for="rule in familyCloseout.surplus_rules"
              :key="'surplus-' + rule.rule_id"
              class="bg-gray-800 rounded-xl p-3 border border-gray-700"
            >
              <div class="flex items-start gap-2 mb-2">
                <span class="inline-flex items-center justify-center w-6 h-6 bg-gray-700 text-gray-300 text-xs font-semibold rounded">{{ rule.order }}</span>
                <span class="text-sm font-medium text-gray-200">{{ rule.rule_name }}</span>
              </div>
              <div class="flex items-center justify-between px-2 gap-3">
                <span class="text-xs text-gray-400">{{ formatAllocation(rule) }}</span>
                <span class="text-sm font-medium tabular-nums text-green-400">{{ formatCurrency(rule.net_after_advances) }}</span>
              </div>
              <div class="flex items-center gap-2 px-2 mt-2">
                <span class="text-xs text-gray-600">→</span>
                <span :class="getDestinationColor(rule.destination_type)" class="text-xs px-2 py-1 rounded-full font-medium">{{ rule.destination_name }}</span>
              </div>
            </div>
          </div>

          <div v-if="familyCloseout.remaining_rules?.length" class="mb-4 space-y-2">
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">After charity</p>
            <div
              v-for="rule in familyCloseout.remaining_rules"
              :key="'remaining-' + rule.rule_id"
              class="bg-gray-800 rounded-xl p-3 border border-gray-700"
            >
              <div class="flex items-start gap-2 mb-2">
                <span class="inline-flex items-center justify-center w-6 h-6 bg-gray-700 text-gray-300 text-xs font-semibold rounded">{{ rule.order }}</span>
                <span class="text-sm font-medium text-gray-200">{{ rule.rule_name }}</span>
              </div>
              <div class="flex items-center justify-between px-2 gap-3">
                <span class="text-xs text-gray-400">{{ formatAllocation(rule) }}</span>
                <span class="text-sm font-medium tabular-nums text-green-400">{{ formatCurrency(rule.net_after_advances) }}</span>
              </div>
              <div class="flex items-center gap-2 px-2 mt-2">
                <span class="text-xs text-gray-600">→</span>
                <span :class="getDestinationColor(rule.destination_type)" class="text-xs px-2 py-1 rounded-full font-medium">{{ rule.destination_name }}</span>
              </div>
            </div>
          </div>

          <div v-if="leftoverSplitMembers.length" class="mb-4">
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2">Leftover split</p>
            <div class="rounded-xl border border-gray-700 overflow-hidden">
              <div
                v-for="member in leftoverSplitMembers"
                :key="'split-' + member.user_id"
                class="flex items-center justify-between gap-3 px-3 py-2.5 border-b border-gray-800 last:border-b-0 bg-gray-800"
              >
                <div class="min-w-0">
                  <p class="text-sm text-gray-200 truncate">{{ member.user_name }}</p>
                  <p class="text-[11px] text-gray-500 tabular-nums">
                    Splits {{ formatCurrency(member.split_spend) }} / income {{ formatCurrency(member.earned_income) }}
                    · {{ (Number(member.share || 0) * 100).toFixed(2) }}%
                  </p>
                </div>
                <span class="text-sm font-semibold tabular-nums text-gray-100">{{ formatCurrency(member.member_pool) }}</span>
              </div>
            </div>
          </div>

          <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2">Your leftover rules</p>
        </template>

        <template v-if="!showClassicNoIncome">
          <div
            v-if="!isFamilyPooledCloseout && isNegativeRemainingAfterExpenses"
            class="mb-4 rounded-lg border border-amber-800/70 bg-amber-950/40 px-3 py-3"
            role="status"
          >
            <p class="text-sm font-medium text-amber-200">
              Remaining is negative this month
            </p>
            <p class="mt-1 text-xs text-amber-100/90 leading-relaxed">
              After income, spending that no fund covered, and any shortfall brought forward, nothing is left
              to allocate. Closeout rules add no money to funds this month. Advances still settle against their
              funds. This unfunded shortfall carries into next month.
            </p>
          </div>

          <div
            v-if="expenseCloseoutBasisLines.length > 0"
            class="mb-4 rounded-lg border border-gray-700 bg-gray-800/60 px-3 py-3"
          >
            <p class="text-xs font-semibold text-gray-300 uppercase tracking-wide mb-2">
              How expenses count here
            </p>
            <ul class="list-disc space-y-1.5 pl-4 text-xs text-gray-400 leading-relaxed">
              <li v-for="(line, idx) in expenseCloseoutBasisLines" :key="'ecb-' + idx">
                {{ line }}
              </li>
            </ul>
            <p v-if="isFamilyPooledCloseout" class="mt-2 text-xs text-gray-500 leading-relaxed">
              Your leftover rules run on
              <span class="text-gray-300">your leftover share</span>
              from the family split above — not on personal income minus these expenses.
            </p>
            <p v-else class="mt-2 text-xs text-gray-500 leading-relaxed">
              <span class="text-gray-300">Remaining</span>
              is gross income, minus any shortfall brought forward, plus any excess from last month, minus
              <span class="text-gray-300">Expenses</span>,
              minus
              <span class="text-gray-300">Gross-base rules</span>.
              Expenses here is spending no fund covered.
              <span class="text-gray-300">Total expenses</span>
              above still includes advances.
              Advances covered by funds are listed on this row and are not subtracted again.
              Each fund rule below still shows that fund's own change, the deposit minus its advances.
              A negative remaining carries to next month.
            </p>
          </div>

          <!-- Summary row -->
          <div class="px-3 py-2 mb-4 text-xs text-gray-400 bg-gray-800 rounded-lg space-y-1.5">
            <div v-if="isFamilyPooledCloseout" class="flex flex-wrap items-center gap-x-1 gap-y-1">
              <span>Your leftover share: <span class="text-gray-200 tabular-nums font-medium">{{ formatCurrency(remainingAfterExpenses) }}</span></span>
            </div>
            <div v-else class="flex flex-wrap items-center gap-x-1 gap-y-1">
              <span v-if="classicShortfallBroughtForward > 0.005">Shortfall brought forward: <span class="text-amber-300 tabular-nums">{{ formatCurrency(classicShortfallBroughtForward) }}</span></span>
              <span v-if="classicShortfallBroughtForward > 0.005" class="text-gray-600" aria-hidden="true">|</span>
              <span v-if="classicExcessBroughtForward > 0.005">Excess from last month: <span class="text-sky-300 tabular-nums">{{ formatCurrency(classicExcessBroughtForward) }}</span></span>
              <span v-if="classicExcessBroughtForward > 0.005" class="text-gray-600" aria-hidden="true">|</span>
              <span>Gross Income: <span class="text-gray-200 tabular-nums">{{ formatCurrency(summary.rule_preview.basis.gross_income) }}</span></span>
              <span class="text-gray-600" aria-hidden="true">|</span>
              <span>Expenses: <span class="text-gray-200 tabular-nums">{{ formatCurrency(classicUnfundedExpenses) }}</span></span>
              <template v-if="Number(summary.rule_preview.basis.advances || 0) > 0.005">
                <span class="text-gray-600" aria-hidden="true">|</span>
                <span>Advances covered by funds: <span class="text-gray-200 tabular-nums">{{ formatCurrency(summary.rule_preview.basis.advances) }}</span></span>
              </template>
              <template v-if="showClassicGrossTaken">
                <span class="text-gray-600" aria-hidden="true">|</span>
                <span>Gross-base rules: <span class="text-gray-200 tabular-nums">−{{ formatCurrency(classicGrossTakenFromPool) }}</span></span>
              </template>
              <span class="text-gray-600" aria-hidden="true">|</span>
              <span>Remaining: <span
                class="tabular-nums font-medium"
                :class="isNegativeRemainingAfterExpenses ? 'text-amber-300' : 'text-gray-200'"
              >{{ formatCurrency(remainingAfterExpenses) }}</span></span>
              <template v-if="classicShortfallCarriedForward > 0.005">
                <span class="text-gray-600" aria-hidden="true">|</span>
                <span>Carried to next month: <span class="text-amber-300 tabular-nums">{{ formatCurrency(classicShortfallCarriedForward) }}</span></span>
              </template>
              <template v-if="classicExcessCarriedForward > 0.005">
                <span class="text-gray-600" aria-hidden="true">|</span>
                <span>Excess passed to next month: <span class="text-sky-300 tabular-nums">{{ formatCurrency(classicExcessCarriedForward) }}</span></span>
              </template>
            </div>
            <p
              v-if="!isFamilyPooledCloseout && !isHardClosed && excessAvailableToCarry > 0.005"
              class="mt-2 text-xs text-gray-500 leading-relaxed"
            >
              Hard close can apply your remaining closeout rules to this remaining amount, or pass it to next month.
            </p>
          </div>

          <!-- Rules list -->
          <div v-if="summary.rule_preview.rules.length === 0" class="text-sm text-gray-500">
            No active closeout rules configured.
          </div>

          <div v-else class="space-y-2">
            <button
              v-for="rule in summary.rule_preview.rules"
              :key="rule.rule_id"
              type="button"
              class="w-full text-left bg-gray-800 rounded-xl p-3 border border-gray-700 transition-colors"
              :class="ruleHasFundAdvances(rule) ? 'hover:bg-gray-700/90 border-amber-800/40 active:bg-gray-700 min-h-11' : 'cursor-default'"
              @click="openFundAdvanceTransactions(rule)"
            >
              <!-- Rule header: order badge + name -->
              <div class="flex items-start gap-2 mb-2">
                <span class="inline-flex items-center justify-center w-6 h-6 bg-gray-700 text-gray-300 text-xs font-semibold rounded">
                  {{ rule.order }}
                </span>
                <span class="text-sm font-medium text-gray-200">{{ rule.rule_name }}</span>
              </div>
              <p
                v-if="ruleHasFundAdvances(rule)"
                class="text-[10px] text-amber-200/80 mb-2 pl-8"
              >
                Tap to view advance transactions for {{ rule.destination_name }}
              </p>

              <!-- Allocation description + net to destination (fund rules net out month advances tagging that fund) -->
              <div class="flex items-center justify-between px-2 mb-2 gap-3">
                <span class="text-xs text-gray-400">{{ formatAllocation(rule) }}</span>
                <div class="flex flex-col items-end gap-0.5 shrink-0 min-w-0">
                  <span
                    :class="rulePreviewNetClass(rulePreviewNet(rule))"
                    class="text-sm font-medium tabular-nums"
                  >
                    {{ formatCurrency(rulePreviewNet(rule)) }}
                  </span>
                  <span
                    v-if="rule.destination_type === 'fund' && rulePreviewAdvanceBefore(rule) >= 0.005"
                    class="text-[10px] text-gray-500 text-right leading-tight tabular-nums max-w-[12rem]"
                  >
                    Rule {{ formatCurrency(rule.projected_amount) }} − advances tagged to fund {{ formatCurrency(rulePreviewAdvanceBefore(rule)) }}
                  </span>
                </div>
              </div>

              <!-- Destination badge -->
              <div class="flex items-center gap-2 px-2">
                <span class="text-xs text-gray-600">→</span>
                <span
                  :class="getDestinationColor(rule.destination_type)"
                  class="text-xs px-2 py-1 rounded-full font-medium"
                >
                  {{ rule.destination_name }}
                </span>
              </div>
            </button>
          </div>
        </template>
      </div>

      <!-- Section 5: Title Savings (hard-closed months only) -->
      <div v-if="isHardClosed && titleSavings.length > 0" class="px-4 mt-6 pb-4">
        <h2 class="text-sm font-semibold text-gray-400 uppercase tracking-wide mb-1">Title Savings</h2>
        <p class="text-xs text-gray-500 mb-3">
          Money set aside by your closeout rules. Mark complete when you have physically
          transferred or spent this amount. Completing a title saving reduces your tracked bank balance.
        </p>
        <div class="space-y-2">
          <div
            v-for="saving in titleSavings"
            :key="saving.id"
            class="flex items-center justify-between gap-3 px-3 py-3 bg-gray-800 rounded-xl border"
            :class="saving.is_completed ? 'border-green-800/60' : 'border-gray-700'"
          >
            <div class="flex-1 min-w-0">
              <div class="flex items-center gap-2 flex-wrap">
                <span class="text-sm font-medium text-gray-200 truncate">{{ saving.title }}</span>
                <span
                  v-if="saving.is_completed"
                  class="shrink-0 inline-block px-2 py-0.5 bg-green-900 text-green-300 text-xs rounded-full font-medium"
                >
                  Done
                </span>
              </div>
              <p
                class="text-sm font-semibold mt-0.5"
                :class="saving.is_completed ? 'text-green-400' : 'text-gray-300'"
              >
                {{ formatCurrency(saving.amount) }}
              </p>
              <p v-if="saving.completed_at" class="text-xs text-gray-500 mt-0.5">
                Completed
                {{ new Date(saving.completed_at).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) }}
              </p>
            </div>
            <div class="shrink-0">
              <button
                v-if="!saving.is_completed"
                type="button"
                class="px-3 py-2 bg-green-700 hover:bg-green-600 text-white text-xs font-medium rounded-lg transition-colors"
                @click="handleCompleteTitleSaving(saving.id)"
              >
                Mark Done
              </button>
              <button
                v-else
                type="button"
                class="px-3 py-2 bg-gray-700 hover:bg-gray-600 text-gray-300 text-xs font-medium rounded-lg transition-colors"
                @click="handleIncompleteTitleSaving(saving.id)"
              >
                Undo
              </button>
            </div>
          </div>
        </div>
      </div>

      <Teleport to="body">
        <div
          v-if="isFundAdvanceTransactionsModalOpen"
          class="fixed inset-0 z-50 bg-black/70"
          @click.self="closeFundAdvanceTransactionsModal"
        >
          <div class="fixed inset-x-0 bottom-0 max-h-[82vh] overflow-hidden rounded-t-2xl border-t border-gray-700 bg-gray-900">
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-800">
              <div class="min-w-0">
                <h3 class="text-sm font-semibold text-gray-100 truncate">
                  Advances — {{ selectedFundAdvanceRule?.destination_name }}
                </h3>
                <p class="text-xs text-gray-400">
                  {{ monthLabel.replace(' Summary', '') }} · tagged to this fund
                </p>
              </div>
              <button
                type="button"
                class="rounded-lg p-2 text-gray-400 hover:bg-gray-800 hover:text-gray-200 transition-colors"
                @click="closeFundAdvanceTransactionsModal"
              >
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>

            <div class="overflow-y-auto px-4 py-3 space-y-2 max-h-[calc(82vh-4rem)]">
              <div v-if="selectedFundAdvanceTransactions.length === 0" class="text-sm text-gray-500 py-8 text-center">
                No advance transactions for this fund in this month.
              </div>

              <template v-else>
                <div
                  v-for="row in selectedFundAdvanceTransactions"
                  :key="`advance-row-${row.id}-${row.transaction_date}-${row.amount}`"
                  class="flex items-center justify-between gap-3 rounded-lg border border-gray-700 bg-gray-800 px-3 py-2.5"
                >
                  <div class="min-w-0">
                    <p class="text-xs text-gray-500">{{ row.transaction_date }}</p>
                    <div class="flex items-center gap-2 min-w-0">
                      <span v-if="row.category_icon" class="text-sm shrink-0">{{ row.category_icon }}</span>
                      <p class="text-sm text-gray-200 truncate">
                        {{ row.description || row.category_name || 'No description' }}
                      </p>
                    </div>
                    <p v-if="!isFamilyPooledCloseout && row.exclude_from_expense_basis" class="text-[11px] text-amber-300 mt-0.5">
                      Excluded from remaining
                    </p>
                    <p v-if="row.is_necessity === false" class="text-[11px] text-violet-300 mt-0.5">
                      Not a necessity
                    </p>
                  </div>
                  <span class="text-sm font-medium shrink-0 tabular-nums text-amber-400">
                    −{{ formatCurrency(row.amount) }}
                  </span>
                </div>

                <div class="flex items-center justify-between gap-3 px-3 py-2.5 mt-2 bg-gray-900/80 rounded-lg border border-gray-600">
                  <span class="text-sm font-semibold text-gray-200">Total advances</span>
                  <span class="text-sm font-semibold shrink-0 text-amber-400 tabular-nums">
                    −{{ formatCurrency(selectedFundAdvanceTransactionsTotal) }}
                  </span>
                </div>
              </template>
            </div>
          </div>
        </div>
      </Teleport>

      <Teleport to="body">
        <div
          v-if="isCategoryTransactionsModalOpen"
          class="fixed inset-0 z-50 bg-black/70"
          @click.self="closeCategoryTransactionsModal"
        >
          <div class="fixed inset-x-0 bottom-0 max-h-[82vh] overflow-hidden rounded-t-2xl border-t border-gray-700 bg-gray-900">
            <div class="flex items-start justify-between gap-2 px-4 py-3 border-b border-gray-800">
              <div class="min-w-0 flex-1">
                <h3 class="text-sm font-semibold text-gray-100 truncate">
                  {{ selectedCategory?.category_name }}
                </h3>
                <p class="text-xs text-gray-400">
                  {{ monthLabel.replace(' Summary', '') }} transactions
                </p>
                <div
                  v-if="selectedCategory?.necessity_bucket && showNecessityDualAmounts"
                  class="mt-2 flex gap-1"
                >
                  <button
                    type="button"
                    class="min-h-9 flex-1 rounded-md px-2 py-1 text-xs font-medium transition-colors"
                    :class="necessityModalScope === 'you' ? 'bg-gray-700 text-white' : 'text-gray-400 hover:bg-gray-800'"
                    @click="necessityModalScope = 'you'"
                  >
                    You
                  </button>
                  <button
                    type="button"
                    class="min-h-9 flex-1 rounded-md px-2 py-1 text-xs font-medium transition-colors"
                    :class="necessityModalScope === 'family' ? 'bg-gray-700 text-white' : 'text-gray-400 hover:bg-gray-800'"
                    @click="necessityModalScope = 'family'"
                  >
                    Family
                  </button>
                </div>
              </div>
              <button
                type="button"
                class="shrink-0 rounded-lg p-2 text-gray-400 hover:bg-gray-800 hover:text-gray-200 transition-colors"
                @click="closeCategoryTransactionsModal"
              >
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>

            <div class="overflow-y-auto px-4 py-3 space-y-2 max-h-[calc(82vh-4rem)]">
              <div v-if="selectedCategoryTransactions.length === 0" class="text-sm text-gray-500 py-8 text-center">
                {{ selectedCategory?.necessity_bucket ? 'No transactions in this group for this month.' : 'No transactions found for this category in this month.' }}
              </div>

              <div
                v-else
                v-for="row in selectedCategoryTransactions"
                :key="`cat-row-${row.id}-${row.transaction_date}-${row.amount}`"
                class="flex overflow-hidden rounded-lg bg-gray-800"
              >
                <div
                  v-if="isCategoryRowOwnedByOther(row)"
                  class="w-1 shrink-0 self-stretch bg-yellow-500"
                ></div>
                <div class="min-w-0 flex-1">
                <div class="flex items-center justify-between gap-3 px-3 py-2.5">
                <div class="min-w-0">
                  <p class="text-xs text-gray-500">{{ row.transaction_date }}</p>
                  <p v-if="isCategoryRowOwnedByOther(row)" class="flex min-w-0 items-center gap-1 text-[11px] text-yellow-400">
                    <svg class="h-3.5 w-3.5 shrink-0" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                      <path d="M9 6a3 3 0 11-6 0 3 3 0 016 0zM17 6a3 3 0 11-6 0 3 3 0 016 0zM12.93 17c.046-.327.07-.66.07-1a6.97 6.97 0 00-1.5-4.33A5 5 0 0119 16v1h-6.07zM6 11a5 5 0 015 5v1H1v-1a5 5 0 015-5z" />
                    </svg>
                    <span class="truncate">{{ row.user_name || 'Family member' }}</span>
                  </p>
                  <p v-else-if="row.user_name" class="text-[11px] text-gray-400 truncate">{{ row.user_name }}</p>
                  <p class="text-sm text-gray-200 truncate">
                    {{ row.description || row.category_name || selectedCategory?.category_name || 'No description' }}
                  </p>
                  <p
                    v-if="selectedCategory?.necessity_bucket && row.description && row.category_name"
                    class="text-[11px] text-gray-400 truncate"
                  >
                    <span v-if="row.category_icon">{{ row.category_icon }} </span>{{ row.category_name }}
                  </p>
                  <div v-if="row.is_split" class="mt-1">
                    <p class="text-[11px] text-purple-300">Split transaction</p>
                    <div
                      v-for="splitRow in row.split_breakdown || []"
                      :key="`split-${row.id}-${splitRow.user_id}`"
                      class="text-[11px] text-gray-400 leading-snug"
                    >
                      {{ splitRow.user_name }} · {{ splitRow.share_percentage }}% · {{ formatCurrency(splitRow.amount) }}
                    </div>
                  </div>
                </div>
                <span
                  class="text-sm font-medium shrink-0 tabular-nums"
                  :class="selectedCategory?.necessity_bucket === 'non_necessity' ? 'text-violet-300' : (selectedCategory?.type === 'expense' ? 'text-red-400' : 'text-green-400')"
                >
                  {{ selectedCategory?.type === 'expense' ? '−' : '+' }}{{ formatCurrency(row.amount) }}
                </span>
                </div>
                <div class="h-2 w-full" :style="categoryRowTypeBarStyle(row, selectedCategory?.type)"></div>
                </div>
              </div>

              <div
                v-if="selectedCategory?.necessity_bucket && selectedCategoryTransactions.length > 0"
                class="flex items-center justify-between gap-3 px-3 py-2.5 bg-gray-900/80 rounded-lg border border-gray-600"
              >
                <span class="text-sm font-semibold text-gray-200">
                  {{ necessityModalScope === 'family' && showNecessityDualAmounts ? 'Family total' : 'Your total' }}
                </span>
                <span
                  class="text-sm font-semibold shrink-0 tabular-nums"
                  :class="selectedCategory?.necessity_bucket === 'non_necessity' ? 'text-violet-300' : 'text-red-400'"
                >
                  −{{ formatCurrency(selectedCategoryTransactionsTotal) }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </Teleport>

      <Teleport to="body">
        <div
          v-if="isSplitHistoryModalOpen"
          class="fixed inset-0 z-50 bg-black/70"
          @click.self="closeSplitHistoryModal"
        >
          <div class="fixed inset-x-0 bottom-0 max-h-[82vh] overflow-hidden rounded-t-2xl border-t border-gray-700 bg-gray-900">
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-800">
              <div class="min-w-0">
                <h3 class="text-sm font-semibold text-gray-100 truncate">
                  {{ splitHistoryModalTitle }}
                </h3>
                <p class="text-xs text-gray-400">
                  {{ monthLabel.replace(' Summary', '') }} split transaction history
                </p>
              </div>
              <button
                type="button"
                class="rounded-lg p-2 text-gray-400 hover:bg-gray-800 hover:text-gray-200 transition-colors"
                @click="closeSplitHistoryModal"
              >
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>

            <div class="overflow-y-auto px-4 py-3 space-y-2 max-h-[calc(82vh-4rem)]">
              <div v-if="splitHistoryGroups.length === 0" class="text-sm text-gray-500 py-8 text-center">
                No split transactions found for this source.
              </div>

              <div
                v-else
                v-for="group in splitHistoryGroups"
                :key="`split-hist-group-${group.category_name}-${group.category_icon || 'none'}`"
                class="space-y-2"
              >
                <div class="flex items-center justify-between gap-2 px-1">
                  <div class="flex items-center gap-2 min-w-0">
                    <span v-if="group.category_icon" class="text-sm shrink-0">{{ group.category_icon }}</span>
                    <h4 class="text-xs font-semibold uppercase tracking-wide text-gray-300 truncate">
                      {{ group.category_name }}
                    </h4>
                  </div>
                  <span
                    :class="group.total > 0.005 ? 'text-green-400' : group.total < -0.005 ? 'text-red-400' : 'text-gray-200'"
                    class="text-xs font-semibold shrink-0 tabular-nums"
                  >
                    {{ group.total > 0.005 ? '+' : '' }}{{ formatCurrency(group.total) }}
                  </span>
                </div>

                <div
                  v-for="row in group.rows"
                  :key="`split-hist-${row.transaction_id}`"
                  class="flex items-center justify-between gap-3 rounded-lg border border-gray-700 bg-gray-800 px-3 py-2.5"
                >
                  <div class="min-w-0">
                    <p class="text-xs text-gray-500">{{ row.transaction_date }}</p>
                    <p v-if="row.description" class="text-sm text-gray-200 truncate">{{ row.description }}</p>
                    <p v-else class="text-sm text-gray-300 truncate">{{ row.category_name }}</p>
                    <p class="text-[11px] text-gray-500 mt-0.5">
                      Total {{ formatCurrency(row.total_amount) }}
                    </p>
                  </div>
                  <span
                    :class="splitHistoryAmountClass(row)"
                    class="text-sm font-medium shrink-0 tabular-nums"
                  >
                    {{ splitHistorySignedAmount(row) > 0.005 ? '+' : '' }}{{ formatCurrency(splitHistorySignedAmount(row)) }}
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </Teleport>
    </div>

    <CloseoutExcessSheet
      :open="excessSheetOpen"
      :amount="excessAvailableToCarry"
      :busy="isClosing"
      :family-pooled="isFamilyPooledCloseout"
      @apply="confirmExcessChoice(false)"
      @pass="confirmExcessChoice(true)"
      @cancel="excessSheetOpen = false"
    />
  </div>
</template>
