import type { WritePhase } from '@/hooks/useOnlineWrite';
import { ar } from '@/i18n/ar';
import { ConfirmBox, Notice, QuietKey } from '@/ui';

interface Write {
  phase: WritePhase;
  error: string | null;
  confirm: () => Promise<void>;
  cancel: () => void;
  dismiss: () => void;
}

/**
 * What an online admin write shows: the confirmation before it is sent, the
 * choice after an answer that proves nothing (send again as it was, or
 * forget it after checking), and a refusal's reason.
 */
export function WritePanel({ write, title, description, confirmLabel, danger = false }: { write: Write; title: string; description?: string | null; confirmLabel: string; danger?: boolean }) {
  if (write.phase === 'confirming' || write.phase === 'sending') {
    return (
      <ConfirmBox
        title={title}
        description={description}
        confirmLabel={write.phase === 'sending' ? ar.common.sending : confirmLabel}
        onConfirm={() => void write.confirm()}
        onCancel={write.cancel}
        busy={write.phase === 'sending'}
        danger={danger}
      />
    );
  }
  if (write.phase === 'uncertain') {
    return (
      <>
        <Notice tone="bad" title={ar.common.uncertainTitle} description={write.error} actionLabel={ar.common.resendSame} onAction={() => void write.confirm()} />
        <QuietKey onPress={write.dismiss}>{ar.common.dismissChecked}</QuietKey>
      </>
    );
  }
  return write.error ? <Notice tone="warn" title={write.error} /> : null;
}
