function trimmedString(value) {
  return typeof value === 'string' ? value.trim() : '';
}

/**
 * Label shown for a linked bank: the user's custom name when set, otherwise the Plaid institution.
 *
 * @param {object|null|undefined} item
 * @param {string} fallback
 * @returns {string}
 */
export function plaidItemLabel(item, fallback = '') {
  if (!item || typeof item !== 'object') {
    return fallback;
  }

  const custom = trimmedString(item.custom_name);
  if (custom !== '') {
    return custom;
  }

  const display = trimmedString(item.display_name);
  if (display !== '') {
    return display;
  }

  const institution = trimmedString(item.institution_name);
  if (institution !== '') {
    return institution;
  }

  return fallback;
}

/**
 * Plaid institution name to show under a custom label. Empty when it would repeat the label.
 *
 * @param {object|null|undefined} item
 * @returns {string}
 */
export function plaidItemInstitutionSubtitle(item) {
  const institution = trimmedString(item?.institution_name);
  if (institution === '') {
    return '';
  }

  const label = plaidItemLabel(item, '');
  if (label.toLowerCase() === institution.toLowerCase()) {
    return '';
  }

  return institution;
}
