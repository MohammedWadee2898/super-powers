import { act, renderHook } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import { useDataTable } from '@/hooks/useDataTable';
import { submissions } from './inertia.jsx';

const filters = { search: '', sort: 'name', direction: 'asc', per_page: 25, filter: {} };
const options = { only: ['rows', 'totals', 'filterOptions', 'filters'], pageOnly: ['rows', 'filters'] };

test('another page, page size or sort reloads the rows only, a filter everything', () => {
    const { result } = renderHook(() => useDataTable('/list', filters, {}, options));

    act(() => result.current.setPage(2));
    act(() => result.current.setPerPage(50));
    act(() => result.current.sort('name'));
    act(() => result.current.setFilter('status', 'active'));

    expect(submissions.map(({ data, options: sent }) => [data.page, data.per_page, data.direction, data.filter.status, sent.only])).toEqual([
        [2, 25, 'asc', undefined, ['rows', 'filters']],
        [undefined, 50, 'asc', undefined, ['rows', 'filters']],
        [undefined, 25, 'desc', undefined, ['rows', 'filters']],
        [undefined, 25, 'asc', 'active', ['rows', 'totals', 'filterOptions', 'filters']],
    ]);
    expect(submissions.every(({ options: sent }) => !('pageOnly' in sent))).toBe(true);
});

test('a page change while a typed search still waits sends the search and reloads everything, once', () => {
    vi.useFakeTimers();
    try {
        const { result } = renderHook(() => useDataTable('/list', filters, {}, options));

        act(() => result.current.setSearch('أحمد'));
        act(() => result.current.setPage(2));
        act(() => vi.advanceTimersByTime(1000));

        expect(submissions.map(({ data, options: sent }) => [data.search, data.page, sent.only])).toEqual([
            ['أحمد', 2, ['rows', 'totals', 'filterOptions', 'filters']],
        ]);
    } finally {
        vi.useRealTimers();
    }
});
