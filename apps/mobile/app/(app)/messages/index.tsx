import { router } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { useDebounced } from '@/hooks/useDebounced';
import { usePaged } from '@/hooks/usePaged';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { DataList, EmptyState, ListRow, LoadingState, ltr, Notice, Screen, SearchInput, SecondaryKey } from '@/ui';

/** F16: subscribers to message (online); a row opens their messages. */
export default function MessageSubscribersScreen() {
  const [search, setSearch] = useState('');
  const term = useDebounced(search.trim(), 300);
  const list = usePaged(['message-subscribers', term], (page, signal) => admin.messageSubscribers(appApi(), { search: term || undefined, page }, signal));
  const messaging = list.first?.messaging;

  return (
    <Screen title={ar.messages.title} onBack={() => router.back()}>
      {messaging && messaging.sms_available === false ? <Notice tone="info" title={ar.messages.noSms} /> : null}
      <SearchInput label={ar.messages.search} value={search} onChange={setSearch} />
      {list.query.isError ? <Notice tone="bad" title={errorText(list.query.error)} actionLabel={ar.common.retry} onAction={() => void list.query.refetch()} /> : null}
      {list.query.isLoading ? <LoadingState /> : null}
      <DataList
        data={list.rows}
        keyOf={(item) => item.id}
        empty={list.query.isSuccess ? <EmptyState label={ar.browse.empty} /> : undefined}
        footer={list.hasMore ? <SecondaryKey onPress={list.loadMore}>{ar.common.more}</SecondaryKey> : undefined}
        render={({ item }) => (
          <ListRow title={item.full_name} detail={[ltr(item.account_number), item.phone ? ltr(item.phone) : ar.messages.noPhone].join(' · ')} onPress={() => router.push(`/collections/${item.id}/messages`)} />
        )}
      />
    </Screen>
  );
}
