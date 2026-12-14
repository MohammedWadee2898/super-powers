import { useQuery } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import type { PerformanceSort } from '@/api/adminTypes';
import { appApi } from '@/api/appClient';
import { BranchPerformanceView } from '@/components/BranchPerformanceView';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { formatMoney } from '@/money/amounts';
import { ChoiceGroup, Figure, ListRow, LoadingState, ltr, Notice, Row, Screen, Section } from '@/ui';

const SORTS: PerformanceSort[] = ['revenue', 'collection', 'debts', 'subscriptions', 'activity'];

/** M14: every branch ranked for the super admin; anyone else sees their own branch. */
export default function BranchPerformanceScreen() {
  const [sort, setSort] = useState<PerformanceSort>('revenue');
  const query = useQuery({ queryKey: ['branch-performance', sort], queryFn: () => admin.branchPerformance(appApi(), sort) });
  const data = query.data;

  return (
    <Screen title={ar.branches.title} onBack={() => router.back()} scroll>
      {query.isError ? <Notice tone="bad" title={errorText(query.error)} actionLabel={ar.common.retry} onAction={() => void query.refetch()} /> : null}
      {query.isLoading ? <LoadingState /> : null}
      {data && 'team' in data ? <BranchPerformanceView detail={data} /> : null}
      {data && 'branches' in data ? (
        <>
          <ChoiceGroup label={ar.branches.sort} options={SORTS.map((value) => ({ value, label: ar.branches.sorts[value] }))} value={sort} onChange={setSort} />
          <Section>
            <Row gap="wide">
              <Figure label={ar.branches.collected} value={formatMoney(data.summary.collected_total)} tone="pay" />
              <Figure label={ar.branches.owed} value={formatMoney(data.summary.owed)} tone="owe" />
            </Row>
          </Section>
          {data.branches.map((branch) => (
            <ListRow
              key={branch.id}
              title={ar.branches.rank(branch.rank, branch.name)}
              detail={ar.branches.row(ltr(formatMoney(branch.collected_total)), ltr(formatMoney(branch.owed)))}
              onPress={() => router.push(`/manage/branches/${branch.id}`)}
            />
          ))}
        </>
      ) : null}
    </Screen>
  );
}
