import { useQuery, useQueryClient } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { WritePanel } from '@/components/WritePanel';
import { useOnlineWrite } from '@/hooks/useOnlineWrite';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { BodyText, EmptyState, ListRow, LoadingState, ltr, Notice, PrimaryKey, QuietKey, Screen, Section, SecondaryKey, Stack, TextInputField } from '@/ui';

/**
 * M19: customer segments (تصنيف الزبائن), as the website's Tariffs page
 * lists, adds and renames them (TariffSegmentPolicy). Each name is saved
 * once per operation; a save without a settling answer comes back here.
 */
export default function SegmentsScreen() {
  const queryClient = useQueryClient();
  const list = useQuery({ queryKey: ['tariff-segments'], queryFn: () => admin.tariffSegments(appApi()) });
  const [name, setName] = useState('');
  const [renaming, setRenaming] = useState<{ id: number; name: string } | null>(null);
  const [done, setDone] = useState<string | null>(null);
  const refresh = async () => {
    await queryClient.invalidateQueries({ queryKey: ['tariff-segments'] });
  };
  const add = useOnlineWrite<{ name: string }, unknown>((body) => admin.createSegment(appApi(), body), {
    scope: 'segment-new',
    onDone: async () => {
      setName('');
      setDone(ar.segments.added);
      await refresh();
    },
  });
  const rename = useOnlineWrite<{ id: number; name: string }, unknown>(({ id, ...body }) => admin.updateSegment(appApi(), id, body), {
    scope: 'segment-rename',
    onDone: async () => {
      setRenaming(null);
      setDone(ar.segments.renamed);
      await refresh();
    },
  });
  const busy = add.phase !== 'idle' || rename.phase !== 'idle';

  return (
    <Screen title={ar.segments.title} onBack={() => router.back()} scroll>
      <BodyText>{ar.segments.hint}</BodyText>
      {list.isError ? <Notice tone="bad" title={errorText(list.error)} actionLabel={ar.common.retry} onAction={() => void list.refetch()} /> : null}
      {done ? <Notice tone="good" title={done} /> : null}
      <WritePanel write={add} title={ar.segments.confirmAddTitle} description={add.pending ? ar.segments.confirmBody(add.pending.name) : null} confirmLabel={ar.segments.confirm} />
      <WritePanel write={rename} title={ar.segments.confirmRenameTitle} description={rename.pending ? ar.segments.confirmBody(rename.pending.name) : null} confirmLabel={ar.segments.confirm} />

      {list.data?.can_create ? (
        <Section title={ar.segments.add}>
          <Stack gap="medium">
            <TextInputField
              label={ar.segments.name}
              value={name}
              onChangeText={(next) => {
                setName(next);
                setDone(null);
              }}
              isDisabled={busy}
            />
            <PrimaryKey onPress={() => add.ask({ name: name.trim() })} isDisabled={busy || name.trim() === ''}>
              {ar.segments.add}
            </PrimaryKey>
          </Stack>
        </Section>
      ) : null}

      {list.isPending ? <LoadingState /> : null}
      {list.data && list.data.data.length === 0 ? <EmptyState label={ar.segments.empty} /> : null}
      <Stack gap="medium">
        {list.data?.data.map((segment) =>
          renaming?.id === segment.id ? (
            <Section key={segment.id}>
              <Stack gap="medium">
                <TextInputField
                  label={ar.segments.name}
                  value={renaming.name}
                  onChangeText={(next) => setRenaming({ id: segment.id, name: next })}
                  isDisabled={busy}
                />
                <PrimaryKey onPress={() => rename.ask({ id: segment.id, name: renaming.name.trim() })} isDisabled={busy || renaming.name.trim() === ''}>
                  {ar.segments.save}
                </PrimaryKey>
                <QuietKey onPress={() => setRenaming(null)}>{ar.segments.cancel}</QuietKey>
              </Stack>
            </Section>
          ) : (
            <ListRow
              key={segment.id}
              title={segment.name}
              detail={ar.segments.count(ltr(segment.subscriptions_count))}
              trailing={
                segment.can_update && !busy ? (
                  <SecondaryKey
                    onPress={() => {
                      setRenaming({ id: segment.id, name: segment.name });
                      setDone(null);
                    }}
                  >
                    {ar.segments.rename}
                  </SecondaryKey>
                ) : undefined
              }
            />
          ),
        )}
      </Stack>
    </Screen>
  );
}
