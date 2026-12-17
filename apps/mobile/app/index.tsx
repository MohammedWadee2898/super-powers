import { Redirect, type Href } from 'expo-router';
import { useEffect, useState } from 'react';

import { resolveStart } from '@/auth/start';
import { LoadingState, Screen } from '@/ui';

/** Start: the page's or the saved company, then the remembered session; no network needed on a phone. */
export default function Index() {
  const [target, setTarget] = useState<Href | null>(null);

  useEffect(() => {
    void (async () => {
      const start = await resolveStart();
      setTarget(start === 'signed-in' ? '/home' : start);
    })();
  }, []);

  if (!target) {
    return (
      <Screen>
        <LoadingState />
      </Screen>
    );
  }
  return <Redirect href={target} />;
}
