import StatementTitle from './StatementTitle';
import { useEffect, useId, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import Modal from '@/Components/UI/Modal';
import Icon from '@/Components/UI/Icon';
import { initials } from '@/lib/format';
import { Button, Chip } from '@heroui/react';
import AccountStatement from './AccountStatement';
import { StandingDiscountBadge } from './AccountSummary';
import StopStandingDiscountButton from './StopStandingDiscountButton';
import { StatementActions, StatementForms } from './StatementForms';
import SubscriptionSwitcher from './SubscriptionSwitcher';
import ArchiveNotice from './ArchiveNotice';

const STATUS_TONES = {
    active: 'success',
    suspended: 'warning',
    disconnected: 'default',
};

/** Placeholder cards and rows while the statement loads. */
function StatementSkeleton() {
    return (
        <div className="animate-pulse space-y-4" aria-hidden="true">
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                {[0, 1, 2, 3].map((card) => (
                    <div key={card} className="h-[118px] rounded-xl border border-gray-100 bg-surface" />
                ))}
            </div>
            <div className="h-28 rounded-panel bg-surface" />
            {[0, 1, 2, 3, 4].map((row) => (
                <div key={row} className="h-16 rounded-row bg-gray-200/70" />
            ))}
        </div>
    );
}

/**
 * A subscription's financial history — their account statement — in a wide
 * pop-up over the list, the height of the screen, closed with its close
 * button, Esc, or a click outside it. Its header names the subscription
 * and puts each movement it may add one click away. `subscription` (from the list's row) fills the header at once;
 * `statement` (the statement's props) fills the rest when it arrives.
 * `initialForm` ('payment', 'charge', 'discount' or 'clearing') opens that form as
 * soon as the statement is there. `onSwitch(header)` opens another of the
 * same person's subscriptions in its place.
 */
export default function StatementModal({ subscription, statement, initialForm = null, focusLineId = null, onSwitch, onClose, onEdit = null }) {
    const titleId = useId();
    // The form open over the statement: 'payment', 'charge' or 'discount', or a line to correct or delete.
    const [openForm, setOpenForm] = useState(null);
    const loaded = Boolean(statement);

    const panelRef = useRef(null);

    // The form asked for at once opens once the statement window has settled (its entrance animations are over): opened in the
    // same moment, its window is left inert under the statement's and a click on its fields would close it. A new
    // `initialForm` replaces whatever form was open.
    useEffect(() => {
        if (!loaded) {
            return undefined;
        }

        if (!initialForm) {
            setOpenForm(null);

            return undefined;
        }

        let current = true;
        const animations = panelRef.current?.closest('.modal__backdrop, [data-react-aria-top-layer]')?.getAnimations?.({ subtree: true }).filter((animation) => Number.isFinite(animation.effect?.getComputedTiming().endTime)) ?? [];
        // Without the animations API (or with none running) one frame is enough to let the window mount.
        const settled = animations.length > 0 ? Promise.race([Promise.allSettled(animations.map((animation) => animation.finished)), new Promise((resolve) => setTimeout(resolve, 1000))]) : new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        settled.then(() => current && setOpenForm(initialForm));

        return () => {
            current = false;
        };
    }, [initialForm, loaded]);
    const header = statement?.subscription ?? subscription;

    return (
        <>
            <Modal show onClose={onClose} maxWidth="full">
                <div ref={panelRef} role="dialog" aria-modal="true" aria-labelledby={titleId} className="gl-statement flex min-h-0 flex-col">
                    <header className="gl-dialog-head grid shrink-0 gap-4 px-4 py-4 sm:px-6">
                        <div className="flex items-start gap-4">
                            <span className="gl-st-av" data-status={header.status} aria-hidden="true">
                                {initials(header.fullName)}
                                <i />
                            </span>
                            <div className="min-w-0 flex-1">
                                <StatementTitle id={titleId} name={header.fullName} as="h3">
                                    {header.statusLabel && (
                                        <Chip size="sm" variant="soft" color={STATUS_TONES[header.status] ?? 'default'} className="gl-st-status">
                                            <i aria-hidden="true" />
                                            {header.statusLabel}
                                        </Chip>
                                    )}
                                    {header.standingDiscount && <StandingDiscountBadge discount={header.standingDiscount} />}
                                    {header.standingDiscount && statement?.canAddDiscount && (
                                        <StopStandingDiscountButton
                                            subscriptionId={header.id}
                                            subscriptionName={header.fullName}
                                            discountLabel={header.standingDiscount.segment ? `${header.standingDiscount.terms}، ${header.standingDiscount.segment}` : header.standingDiscount.terms}
                                        />
                                    )}
                                </StatementTitle>
                                <p className="gl-sub mt-2 text-[13.5px]!">
                                    {header.subscriberNumber && (
                                        <>
                                            مشترك <span dir="ltr">{header.subscriberNumber}</span>،{' '}
                                        </>
                                    )}
                                    {header.accountNumber && (
                                        <>
                                            حساب <span dir="ltr">{header.accountNumber}</span>،{' '}
                                        </>
                                    )}
                                    {header.tariffCategoryLabel && (
                                        <>
                                            {header.tariffCategoryLabel}
                                            {header.tariffSegmentName && ` (${header.tariffSegmentName})`}،{' '}
                                        </>
                                    )}
                                    {header.meterBoxNumber && `طبلون ${header.meterBoxNumber}، `}
                                    {header.branchName}
                                </p>
                            </div>
                            <div className="flex shrink-0 items-center gap-2">
                                {onEdit && statement?.canUpdate && (
                                    <Button data-raw="" variant="ghost" onClick={() => onEdit(header)} aria-label="تعديل البيانات" title="تعديل البيانات" className="gl-ib">
                                        <Icon name="pencil" className="h-[18px] w-[18px]" />
                                    </Button>
                                )}
                                <Link
                                    href={`/subscriptions/${header.id}/statement${focusLineId ? `?transaction=${focusLineId}` : ''}`}
                                    title="فتح الكشف في صفحة مستقلة"
                                    aria-label="فتح الكشف في صفحة مستقلة"
                                    className="gl-ib"
                                >
                                    <Icon name="external" className="h-[18px] w-[18px]" />
                                </Link>
                                <Button data-raw="" variant="ghost" onClick={onClose} aria-label="إخفاء الكشف" title="إخفاء (Esc)" className="gl-ib">
                                    <Icon name="close" className="h-[18px] w-[18px]" />
                                </Button>
                            </div>
                        </div>
                    </header>

                    <div className="gl-statement-body min-h-0 flex-1 overflow-y-auto" aria-busy={!statement}>
                        <ArchiveNotice subscription={header} />
                        {statement ? (
                            <>
                                <AccountStatement
                                    key={statement.subscription.id}
                                    subscription={statement.subscription}
                                    entries={statement.entries}
                                    summary={statement.summary}
                                    paymentMethods={statement.paymentMethods}
                                    transactionTypes={statement.transactionTypes}
                                    onAction={(action, entry) => setOpenForm({ action, entry })}
                                    focusLineId={focusLineId}
                                    actions={
                                        <StatementActions
                                            canRecordPayment={statement.canRecordPayment}
                                            canRecordSplitPayment={statement.canRecordSplitPayment}
                                            canAddCharge={statement.canAddCharge}
                                            canAddDiscount={statement.canAddDiscount}
                                            canAddClearing={statement.canAddClearing}
                                            onOpen={setOpenForm}
                                        />
                                    }
                                    between={
                                        <SubscriptionSwitcher
                                            subscriberNumber={statement.subscription.subscriberNumber}
                                            subscriptions={statement.subscriptions}
                                            currentId={statement.subscription.id}
                                            onSelect={onSwitch}
                                        />
                                    }
                                />
                            </>
                        ) : (
                            <StatementSkeleton />
                        )}
                    </div>
                </div>
            </Modal>

            {statement && <StatementForms statement={statement} openForm={openForm} onClose={() => setOpenForm(null)} onOpen={setOpenForm} />}
        </>
    );
}
