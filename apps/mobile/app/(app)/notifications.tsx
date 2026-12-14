import { useQueryClient } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { useOneAtATime } from '@/hooks/useOneAtATime';
import { usePaged } from '@/hooks/usePaged';
import { ar } from '@/i18n/ar';
import { notificationText } from '@/i18n/notificationText';
import { localDateTime } from '@/lib/dates';
import { errorText } from '@/lib/errorText';
import { newOperationId } from '@/lib/ids';
import { sendIdempotent } from '@/sync/idempotent';
import { DataList, EmptyState, ListRow, LoadingState, ltr, Notice, Screen, SecondaryKey, StatusPill } from '@/ui';

/** The bell: what the user's own actions did; marking them read carries an operation_id. */
export default function NotificationsScreen() {
  const list = usePaged(['notifications-list'], (page) => admin.notifications(appApi(), page));
  const oneAtATime = useOneAtATime();
  const queryClient = useQueryClient();
  const [error, setError] = useState<string | null>(null);
  const unread = list.first?.unread_count ?? 0;

  const markAllRead = () =>
    oneAtATime.run(async () => {
      setError(null);
      const operationId = newOperationId();
      const outcome = await sendIdempotent(() => admin.readNotifications(appApi(), { operation_id: operationId }));
      if (outcome.status === 'done') {
        // The home badge reads the same notifications.
        await queryClient.invalidateQueries({ queryKey: ['notifications'] });
        await list.query.refetch();
      } else {
        setError(outcome.error?.message ?? ar.common.offline);
      }
    });

  return (
    <Screen
      title={ar.notifications.title}
      onBack={() => router.back()}
      footer={unread > 0 ? <SecondaryKey onPress={() => void markAllRead()}>{ar.notifications.markRead}</SecondaryKey> : null}
    >
      {unread > 0 ? <StatusPill label={ar.notifications.unread(unread)} tone="info" /> : null}
      {error ? <Notice tone="warn" title={error} /> : null}
      {list.query.isError ? <Notice tone="bad" title={errorText(list.query.error)} actionLabel={ar.common.retry} onAction={() => void list.query.refetch()} /> : null}
      {list.query.isLoading ? <LoadingState /> : null}
      <DataList
        data={list.rows}
        keyOf={(item) => item.id}
        empty={list.query.isSuccess ? <EmptyState label={ar.notifications.empty} /> : undefined}
        footer={list.hasMore ? <SecondaryKey onPress={list.loadMore}>{ar.common.more}</SecondaryKey> : undefined}
        render={({ item }) => {
          const text = notificationText(item.action, item.subject);
          return (
            <ListRow
              title={text.title}
              detail={[text.detail, ltr(localDateTime(item.created_at))].filter(Boolean).join(' · ')}
              trailing={item.read_at ? undefined : <StatusPill label={ar.notifications.new} tone="info" />}
            />
          );
        }}
      />
    </Screen>
  );
}
