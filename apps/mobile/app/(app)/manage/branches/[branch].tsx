import { useQuery } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { BranchPerformanceView } from '@/components/BranchPerformanceView';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { LoadingState, Notice, Screen } from '@/ui';

/** One branch's performance (from the ranked list). */
export default function BranchPerformanceDetailScreen() {
  const { branch } = useLocalSearchParams<{ branch: string }>();
  const query = useQuery({ queryKey: ['branch-performance-detail', Number(branch)], queryFn: () => admin.branchPerformanceDetail(appApi(), Number(branch)) });

  return (
    <Screen title={ar.branches.title} onBack={() => router.back()} scroll>
      {query.isError ? <Notice tone="bad" title={errorText(query.error)} actionLabel={ar.common.retry} onAction={() => void query.refetch()} /> : null}
      {query.data ? <BranchPerformanceView detail={query.data} /> : query.isLoading ? <LoadingState /> : null}
    </Screen>
  );
}
