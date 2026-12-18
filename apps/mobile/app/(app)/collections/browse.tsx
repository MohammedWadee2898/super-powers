import { router } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { useDebounced } from '@/hooks/useDebounced';
import { usePaged } from '@/hooks/usePaged';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { formatMoney } from '@/money/amounts';
import { hasScreen } from '@/screens/catalog';
import { useSessionStore } from '@/store/session';
import { BodyText, ChoiceGroup, DataList, EmptyState, ListRow, LoadingState, ltr, Notice, Screen, SearchInput, SecondaryKey } from '@/ui';

type Status = keyof typeof ar.browse.statuses;
type Balance = keyof typeof ar.browse.balances;

/** M04: browse and filter subscribers (online); a row opens the subscriber page. */
export default function BrowseSubscribersScreen() {
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState<Status>('active');
  const [balance, setBalance] = useState<Balance>('all');
  const term = useDebounced(search.trim(), 300);
  const canRegister = hasScreen(useSessionStore((state) => state.me)?.screens, 'subscriptions.create');
  const list = usePaged(['browse', term, status, balance], (page, signal) =>
    admin.browseSubscriptions(appApi(), { search: term || undefined, status: status === 'all' ? undefined : status, balance: balance === 'all' ? undefined : balance, page }, signal),
  );

  return (
    <Screen title={ar.browse.title} onBack={() => router.back()}>
      {canRegister ? <SecondaryKey onPress={() => router.push('/subscribers/new')}>{ar.subscriberForm.add}</SecondaryKey> : null}
      <SearchInput label={ar.browse.search} value={search} onChange={setSearch} />
      <ChoiceGroup label={ar.browse.status} options={(Object.keys(ar.browse.statuses) as Status[]).map((value) => ({ value, label: ar.browse.statuses[value] }))} value={status} onChange={setStatus} />
      <ChoiceGroup label={ar.browse.balance} options={(Object.keys(ar.browse.balances) as Balance[]).map((value) => ({ value, label: ar.browse.balances[value] }))} value={balance} onChange={setBalance} />
      {list.query.isError ? <Notice tone="bad" title={errorText(list.query.error)} actionLabel={ar.common.retry} onAction={() => void list.query.refetch()} /> : null}
      {list.query.isLoading ? <LoadingState /> : null}
      <DataList
        data={list.rows}
        keyOf={(item) => item.id}
        empty={list.query.isSuccess ? <EmptyState label={ar.browse.empty} /> : undefined}
        footer={list.hasMore ? <SecondaryKey onPress={list.loadMore}>{ar.common.more}</SecondaryKey> : undefined}
        render={({ item }) => (
          <ListRow
            title={item.full_name}
            detail={[ltr(item.account_number), item.status_label, item.phone ? ltr(item.phone) : null].filter(Boolean).join(' · ')}
            trailing={<BodyText>{`${ltr(formatMoney(item.balance))} ${ar.common.shekel}`}</BodyText>}
            onPress={() => router.push(`/collections/${item.id}`)}
          />
        )}
      />
    </Screen>
  );
}
