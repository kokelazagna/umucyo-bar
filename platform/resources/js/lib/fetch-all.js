// Every row of a paginated GET /api/v1 list (100 a request, at most `max` rows): for pickers such as
// the products and suppliers of a purchase form, where the whole short list is needed at once.
import { api } from '../api';

export async function fetchAll(endpoint, query = {}, { max = 1000, signal } = {}) {
    const rows = [];
    for (let page = 1; rows.length < max; page += 1) {
        const response = await api(endpoint, { query: { ...query, page, per_page: 100 }, signal });
        rows.push(...response.data);
        const last = response.meta?.last_page ?? 1;
        if (response.meta?.current_page >= last || response.data.length < 100) break;
    }
    return rows.slice(0, max);
}
