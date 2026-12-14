import { useQuery } from '@tanstack/react-query';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';

/** The first page of the user's notifications and the unread count (the bell). */
export function useNotifications(page = 1) {
  return useQuery({ queryKey: ['notifications', page], queryFn: () => admin.notifications(appApi(), page), retry: false });
}
