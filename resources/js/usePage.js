import { ref, watch } from 'vue';
import api from './api';
import { toastError } from './store';

/** Paginated list that reloads when its filters change (while typing: after a very short rest). */
export function usePage(url, filters) {
    const page = ref(null);
    const loading = ref(true);
    let latest = 0;
    let timer;

    async function load(number = 1, append = false) {
        const mine = ++latest;
        loading.value = true;
        try {
            const data = await api.get(url, { ...filters, page: number });
            if (mine !== latest) return;
            if (append) {
                const shown = new Set(page.value.data.map((row) => row.id));
                data.data = [...page.value.data, ...data.data.filter((row) => !shown.has(row.id))];
            }
            page.value = data;
        } catch (e) {
            if (mine === latest) toastError(e);
        } finally {
            if (mine === latest) loading.value = false;
        }
    }

    /** Adds the next page under the rows already shown. */
    function more() {
        if (!loading.value && page.value && page.value.current_page < page.value.last_page) load(page.value.current_page + 1, true);
    }

    watch(() => ({ ...filters }), (now, old) => {
        clearTimeout(timer);
        timer = setTimeout(() => load(), now.search === old.search || !now.search ? 0 : 150);
    });
    load();

    return { page, loading, load, more, reload: () => load(page.value?.current_page ?? 1) };
}
