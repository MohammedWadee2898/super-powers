import type { WritePhase } from '@/hooks/useOnlineWrite';
import { ar } from '@/i18n/ar';
import { ConfirmBox, Notice, QuietKey } from '@/ui';

interface Write {
  phase: WritePhase;
  /** A kept money item says what it is (pending_money.summary). */
  pending?: { summary?: string } | object | null;
  error: string | null;
  confirm: () => Promise<void>;
  cancel: () => void;
  dismiss: () => void;
}

function summaryOf(pending: Write['pending']): string | null {
  return pending && 'summary' in pending && typeof pending.summary === 'string' ? pending.summary : null;
}

/**
 * What an online admin write shows: the confirmation before it is sent, the
 * choice after an answer that proves nothing (send again as it was, or
 * forget it after checking), and a refusal's reason.
 */
export function WritePanel({
  write,
  title,
  description,
  confirmLabel,
  danger = false,
  refusal,
}: {
  write: Write;
  title: string;
  description?: string | null;
  confirmLabel: string;
  danger?: boolean;
  /** How a refusal reads here, when the form shows its reasons under the fields. */
  refusal?: string | null;
}) {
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
        <Notice
          tone="bad"
          title={ar.common.uncertainTitle}
          description={[summaryOf(write.pending), write.error].filter(Boolean).join('\n')}
          actionLabel={ar.common.resendSame}
          onAction={() => void write.confirm()}
        />
        <QuietKey onPress={write.dismiss}>{ar.common.dismissChecked}</QuietKey>
      </>
    );
  }
  return write.error ? <Notice tone="warn" title={refusal ?? write.error} /> : null;
}
