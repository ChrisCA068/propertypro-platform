import { computed, ref } from 'vue';

const STORAGE_KEY = 'propertypro_compare_slugs';
export const MAX_COMPARE_PROPERTIES = 4;

const compareSlugs = ref([]);
const compareLimitWarning = ref('');
let initialized = false;

function normalizeSlugs(list) {
    if (!Array.isArray(list)) return [];
    const seen = new Set();
    const cleaned = [];
    for (const item of list) {
        if (typeof item !== 'string') continue;
        const trimmed = item.trim();
        if (!trimmed || !/^[A-Za-z0-9_-]+$/.test(trimmed)) continue;
        if (!seen.has(trimmed)) {
            seen.add(trimmed);
            cleaned.push(trimmed);
            if (cleaned.length >= MAX_COMPARE_PROPERTIES) break;
        }
    }
    return cleaned;
}

function readFromStorage() {
    if (typeof window === 'undefined') return [];
    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        if (!raw) return [];
        const parsed = JSON.parse(raw);
        return normalizeSlugs(parsed);
    } catch {
        return [];
    }
}

function writeToStorage(slugs) {
    if (typeof window === 'undefined') return;
    try {
        if (!slugs.length) {
            window.localStorage.removeItem(STORAGE_KEY);
        } else {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(slugs));
        }
    } catch {
        // Ignore storage quota or private-mode access errors.
    }
}

function ensureInitialized() {
    if (initialized) return;
    initialized = true;
    compareSlugs.value = readFromStorage();
    if (typeof window !== 'undefined') {
        window.addEventListener('storage', (event) => {
            if (event.key === STORAGE_KEY) {
                compareSlugs.value = readFromStorage();
            }
        });
    }
}

export function useCompareStore() {
    ensureInitialized();

    const syncFromStorage = () => {
        compareSlugs.value = readFromStorage();
    };

    const setCompareSlugs = (nextSlugs) => {
        const normalized = normalizeSlugs(nextSlugs);
        compareSlugs.value = normalized;
        writeToStorage(normalized);
        if (normalized.length < MAX_COMPARE_PROPERTIES) {
            compareLimitWarning.value = '';
        }
    };

    const isCompared = (slug) => compareSlugs.value.includes(slug);

    const toggleCompare = (slug) => {
        if (!slug || typeof slug !== 'string') return false;
        compareLimitWarning.value = '';

        const idx = compareSlugs.value.indexOf(slug);
        if (idx !== -1) {
            const next = [...compareSlugs.value];
            next.splice(idx, 1);
            setCompareSlugs(next);
            return true;
        }

        if (compareSlugs.value.length >= MAX_COMPARE_PROPERTIES) {
            compareLimitWarning.value = `Comparison limit reached: you can compare up to ${MAX_COMPARE_PROPERTIES} properties at once. Remove a selected property first.`;
            return false;
        }

        setCompareSlugs([...compareSlugs.value, slug]);
        return true;
    };

    const appendCompare = (slug) => {
        if (!slug || typeof slug !== 'string') return false;
        compareLimitWarning.value = '';
        if (isCompared(slug)) {
            return true;
        }
        if (compareSlugs.value.length >= MAX_COMPARE_PROPERTIES) {
            compareLimitWarning.value = `Comparison limit reached: you can compare up to ${MAX_COMPARE_PROPERTIES} properties at once. Remove one from your tray before adding this property.`;
            return false;
        }
        setCompareSlugs([...compareSlugs.value, slug]);
        return true;
    };

    const removeCompare = (slug) => {
        compareLimitWarning.value = '';
        setCompareSlugs(compareSlugs.value.filter((s) => s !== slug));
    };

    const clearCompare = () => {
        compareLimitWarning.value = '';
        setCompareSlugs([]);
    };

    const pruneInvalidSlugs = (validSlugs) => {
        const validSet = new Set(Array.isArray(validSlugs) ? validSlugs : []);
        const filtered = compareSlugs.value.filter((s) => validSet.has(s));
        if (filtered.length !== compareSlugs.value.length) {
            setCompareSlugs(filtered);
        }
    };

    const clearCompareWarning = () => {
        compareLimitWarning.value = '';
    };

    const compareQueryIds = computed(() => compareSlugs.value.join(','));

    return {
        compareSlugs,
        compareLimitWarning,
        compareQueryIds,
        syncFromStorage,
        setCompareSlugs,
        isCompared,
        toggleCompare,
        appendCompare,
        removeCompare,
        clearCompare,
        pruneInvalidSlugs,
        clearCompareWarning,
    };
}
