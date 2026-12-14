import { DangerKey, PrimaryKey, SecondaryKey } from './Keys';
import { Section } from './Section';
import { BodyText } from './Typography';

/**
 * The second step of every money or approval action: what will happen, said
 * plainly, then «تأكيد» or «إلغاء».
 */
export function ConfirmBox({
  title,
  description,
  confirmLabel,
  cancelLabel = 'إلغاء',
  onConfirm,
  onCancel,
  busy = false,
  danger = false,
}: {
  title: string;
  description?: string | null;
  confirmLabel: string;
  cancelLabel?: string;
  onConfirm: () => void;
  onCancel: () => void;
  busy?: boolean;
  danger?: boolean;
}) {
  const Confirm = danger ? DangerKey : PrimaryKey;
  return (
    <Section title={title}>
      {description ? <BodyText>{description}</BodyText> : null}
      <Confirm onPress={onConfirm} isDisabled={busy}>
        {confirmLabel}
      </Confirm>
      <SecondaryKey onPress={onCancel} isDisabled={busy}>
        {cancelLabel}
      </SecondaryKey>
    </Section>
  );
}
