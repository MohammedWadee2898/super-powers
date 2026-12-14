import type { BranchPerformanceDetail } from '@/api/adminTypes';
import { ar } from '@/i18n/ar';
import { formatMoney } from '@/money/amounts';
import { BodyText, Figure, ListRow, Row, Section, StatusPill } from '@/ui';

/** One branch's performance: its totals and its team. */
export function BranchPerformanceView({ detail }: { detail: BranchPerformanceDetail }) {
  const { branch } = detail;
  return (
    <>
      <Section title={branch.name}>
        <Row gap="wide">
          <Figure label={ar.branches.charges} value={formatMoney(branch.charges_total)} />
          <Figure label={ar.branches.collected} value={formatMoney(branch.collected_total)} tone="pay" />
          <Figure label={ar.branches.owed} value={formatMoney(branch.owed)} tone="owe" />
        </Row>
        <BodyText muted>{ar.branches.subscriptions(branch.active_subscriptions, branch.subscriptions)}</BodyText>
        <BodyText muted>{ar.branches.entries(branch.today_entries, branch.week_entries)}</BodyText>
      </Section>
      {detail.team.length > 0 ? (
        <Section title={ar.branches.team}>
          {detail.team.map((member) => (
            <ListRow key={member.id} title={member.name} detail={ar.branches.member(member.role_label, member.recorded_count)} trailing={member.is_active === false ? <StatusPill label={ar.branches.inactive} /> : undefined} />
          ))}
        </Section>
      ) : null}
    </>
  );
}
