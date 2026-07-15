import {
  computed,
  ref,
  unref,
} from 'vue';

/**
 * Normaliza texto para búsquedas tolerantes a mayúsculas, tildes y espacios.
 */
export function normalizeSearchText(value) {
  return String(value ?? '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLocaleLowerCase('es')
    .replace(/\s+/g, ' ')
    .trim();
}

function collectValues(value, output, seen, depth = 0) {
  if (value === null || value === undefined || depth > 5) {
    return;
  }

  if (
    typeof value === 'string'
    || typeof value === 'number'
    || typeof value === 'boolean'
  ) {
    output.push(String(value));
    return;
  }

  if (value instanceof Date) {
    output.push(value.toISOString());
    return;
  }

  if (Array.isArray(value)) {
    value.forEach(item => collectValues(item, output, seen, depth + 1));
    return;
  }

  if (typeof value === 'object') {
    if (seen.has(value)) return;
    seen.add(value);

    Object.values(value).forEach(item =>
      collectValues(item, output, seen, depth + 1),
    );
  }
}

/**
 * Convierte valores simples, arreglos u objetos anidados en texto buscable.
 */
export function buildSearchText(value) {
  const output = [];
  collectValues(value, output, new WeakSet());
  return normalizeSearchText(output.join(' '));
}

/**
 * Filtrado local reutilizable para listados Inertia/Vue.
 * Cada palabra escrita debe existir en el texto buscable del registro.
 */
export function useTableSearch(itemsSource, selector = item => item) {
  const query = ref('');

  const allItems = computed(() => {
    const resolved = typeof itemsSource === 'function'
      ? itemsSource()
      : unref(itemsSource);

    return Array.isArray(resolved) ? resolved : [];
  });

  const normalizedQuery = computed(() =>
    normalizeSearchText(query.value),
  );

  const tokens = computed(() =>
    normalizedQuery.value
      ? normalizedQuery.value.split(' ').filter(Boolean)
      : [],
  );

  const filteredItems = computed(() => {
    if (!tokens.value.length) return allItems.value;

    return allItems.value.filter(item => {
      const searchableText = buildSearchText(selector(item));
      return tokens.value.every(token => searchableText.includes(token));
    });
  });

  const totalItems = computed(() => allItems.value.length);
  const filteredCount = computed(() => filteredItems.value.length);
  const hasQuery = computed(() => tokens.value.length > 0);

  function clearSearch() {
    query.value = '';
  }

  return {
    query,
    allItems,
    filteredItems,
    totalItems,
    filteredCount,
    hasQuery,
    clearSearch,
  };
}
