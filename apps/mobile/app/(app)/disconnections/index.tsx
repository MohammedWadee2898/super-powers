import { useQuery } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { ChoiceGroup, DataList, EmptyState, ListRow, LoadingState, ltr, Notice, Screen } from '@/ui';

/** M16: the branch's disconnection lists (online only). */
export default function DisconnectionListsScreen() {
  const [state, setState] = useState<'open' | 'closed'>('open');
  const query = useQuery({ queryKey: ['disconnection-lists', state], queryFn: () => admin.disconnectionLists(appApi(), state) });

  return (
    <Screen title={ar.disconnections.title} onBack={() => router.back()}>
      <ChoiceGroup label={ar.disconnections.state} options={(['open', 'closed'] as const).map((value) => ({ value, label: ar.disconnections.states[value] }))} value={state} onChange={setState} />
      {query.isError ? <Notice tone="bad" title={errorText(query.error)} actionLabel={ar.common.retry} onAction={() => void query.refetch()} /> : null}
      {query.isLoading ? <LoadingState /> : null}
      <DataList
        data={query.data?.data ?? []}
        keyOf={(list) => list.id}
        empty={query.isSuccess ? <EmptyState label={ar.disconnections.empty} /> : undefined}
        render={({ item: list }) => (
          <ListRow
            title={list.title}
            detail={`${list.branch_name} · ${ar.disconnections.listRow(list.scheduled_count, list.overdue_count, list.next_date ? ltr(list.next_date) : null)}`}
            onPress={() => router.push(`/disconnections/${list.id}`)}
          />
        )}
      />
    </Screen>
  );
}
