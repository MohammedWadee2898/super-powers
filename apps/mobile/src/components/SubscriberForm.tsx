import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import type { SubscriptionFields, SubscriptionFormOptions } from '@/api/adminTypes';
import { appApi } from '@/api/appClient';
import { useDebounced } from '@/hooks/useDebounced';
import { ar } from '@/i18n/ar';
import { statusOptions, type DraftField, type SubscriberDraft } from '@/subscriptions/form';
import { BodyText, CheckBox, ChoiceGroup, ListRow, ltr, Notice, QuietKey, SearchInput, Section, Stack, TextInputField } from '@/ui';

const NONE = 'none';

/**
 * The website's subscriber form (Subscriptions/Create, Edit) for the app:
 * the same fields and choices, the minimum charge and kilo price only for
 * whoever may set them, and the meter box found by searching. Each error
 * shows under its field: the server's after it answers, the form's own
 * checks before.
 */
export function SubscriberForm({
  draft,
  onChange,
  form,
  existing,
  errors,
  isDisabled,
}: {
  draft: SubscriberDraft;
  onChange: (change: Partial<SubscriberDraft>) => void;
  form: SubscriptionFormOptions;
  existing: SubscriptionFields | null;
  errors: Partial<Record<DraftField, string>>;
  isDisabled: boolean;
}) {
  const field = (name: DraftField) => errors[name] ?? null;
  const breaker = form.circuit_breakers.find((item) => item.id === draft.circuit_breaker_id);

  return (
    <Stack gap="large">
      <Section>
        <Stack gap="medium">
          <TextInputField label={ar.subscriberForm.fullName} value={draft.full_name} onChangeText={(full_name) => onChange({ full_name })} error={field('full_name')} isDisabled={isDisabled} />
          <TextInputField label={ar.subscriberForm.subscriptionName} value={draft.subscription_name} onChangeText={(subscription_name) => onChange({ subscription_name })} error={field('subscription_name')} isDisabled={isDisabled} />
          <TextInputField label={ar.subscriberForm.nationalId} value={draft.national_id} onChangeText={(national_id) => onChange({ national_id })} keyboardType="number-pad" ltr error={field('national_id')} isDisabled={isDisabled} />
          <TextInputField
            label={existing ? ar.subscriberForm.subscriptionPhone : ar.subscriberForm.phone}
            value={draft.phone}
            onChangeText={(phone) => onChange({ phone })}
            keyboardType="phone-pad"
            ltr
            error={field('phone')}
            isDisabled={isDisabled}
          />
          <TextInputField label={ar.subscriberForm.address} value={draft.address} onChangeText={(address) => onChange({ address })} error={field('address')} isDisabled={isDisabled} multiline />
        </Stack>
      </Section>

      {form.can_choose_branch && form.branches.length > 0 ? (
        <Section title={ar.subscriberForm.branch}>
          <ChoiceGroup
            label={ar.subscriberForm.branch}
            options={form.branches.map((branch) => ({ value: String(branch.id), label: branch.name }))}
            value={draft.branch_id === null ? null : String(draft.branch_id)}
            onChange={(value) => onChange({ branch_id: Number(value), meter_box: null })}
            isDisabled={isDisabled}
          />
          {field('branch_id') ? <Notice tone="bad" title={field('branch_id') ?? ''} /> : null}
        </Section>
      ) : null}

      <Section title={ar.subscriberForm.meterBox}>
        <MeterBoxPicker value={draft.meter_box} branchId={form.can_choose_branch ? draft.branch_id : null} onChange={(meter_box) => onChange({ meter_box })} error={field('meter_box')} isDisabled={isDisabled} />
      </Section>

      <Section title={ar.subscriberForm.tariff}>
        <Stack gap="medium">
          <ChoiceGroup
            label={ar.subscriberForm.tariff}
            options={form.tariffs.map((tariff) => ({ value: String(tariff.id), label: tariff.label }))}
            value={draft.tariff_id === null ? null : String(draft.tariff_id)}
            onChange={(value) => onChange({ tariff_id: Number(value) })}
            isDisabled={isDisabled}
          />
          {field('tariff_id') ? <Notice tone="bad" title={field('tariff_id') ?? ''} /> : null}
          <BodyText>{ar.subscriberForm.segment}</BodyText>
          <ChoiceGroup
            label={ar.subscriberForm.segment}
            options={[{ value: NONE, label: ar.subscriberForm.noSegment }, ...form.segments.map((segment) => ({ value: String(segment.id), label: segment.name }))]}
            value={draft.tariff_segment_id === null ? NONE : String(draft.tariff_segment_id)}
            onChange={(value) => onChange({ tariff_segment_id: value === NONE ? null : Number(value) })}
            isDisabled={isDisabled}
          />
          {form.can_edit_kilowatt_price ? (
            <TextInputField
              label={ar.subscriberForm.kilowattPrice}
              value={draft.kilowatt_price}
              onChangeText={(kilowatt_price) => onChange({ kilowatt_price })}
              keyboardType="decimal-pad"
              ltr
              error={field('kilowatt_price')}
              isDisabled={isDisabled}
            />
          ) : null}
        </Stack>
      </Section>

      <Section title={ar.subscriberForm.status}>
        <Stack gap="medium">
          <ChoiceGroup label={ar.subscriberForm.status} options={statusOptions(form, existing)} value={draft.status} onChange={(status) => onChange({ status })} isDisabled={isDisabled} />
          {field('status') ? <Notice tone="bad" title={field('status') ?? ''} /> : null}
          <BodyText>{ar.subscriberForm.accountingType}</BodyText>
          <ChoiceGroup label={ar.subscriberForm.accountingType} options={form.accounting_types} value={draft.accounting_type} onChange={(accounting_type) => onChange({ accounting_type })} isDisabled={isDisabled} />
          <TextInputField
            label={ar.subscriberForm.initialReading}
            value={draft.initial_reading}
            onChangeText={(initial_reading) => onChange({ initial_reading })}
            keyboardType="decimal-pad"
            ltr
            error={field('initial_reading')}
            isDisabled={isDisabled}
          />
        </Stack>
      </Section>

      <Section title={ar.subscriberForm.circuitBreaker}>
        <Stack gap="medium">
          <ChoiceGroup
            label={ar.subscriberForm.circuitBreaker}
            options={[{ value: NONE, label: ar.subscriberForm.noBreaker }, ...form.circuit_breakers.map((item) => ({ value: String(item.id), label: ar.subscriberForm.ampere(String(item.ampere)) }))]}
            value={draft.circuit_breaker_id === null ? NONE : String(draft.circuit_breaker_id)}
            onChange={(value) => onChange({ circuit_breaker_id: value === NONE ? null : Number(value) })}
            isDisabled={isDisabled}
          />
          {form.can_edit_minimum_charge ? (
            <TextInputField
              label={ar.subscriberForm.minimumCharge}
              value={draft.minimum_charge}
              onChangeText={(minimum_charge) => onChange({ minimum_charge })}
              keyboardType="decimal-pad"
              ltr
              error={field('minimum_charge')}
              isDisabled={isDisabled}
            />
          ) : (
            <BodyText>{breaker ? `${ar.subscriberForm.minimumCharge}: ${ltr(breaker.minimum_payment)}` : ar.subscriberForm.minimumChargeFixed}</BodyText>
          )}
        </Stack>
      </Section>

      <Section title={ar.subscriberForm.subscriptionFee}>
        {existing?.subscription_fee_charged ? (
          <BodyText>{`${ar.subscriberForm.feeCharged} ${ltr(existing.subscription_fee)}`}</BodyText>
        ) : (
          <Stack gap="medium">
            <TextInputField
              label={ar.subscriberForm.subscriptionFee}
              value={draft.subscription_fee}
              onChangeText={(subscription_fee) => onChange({ subscription_fee })}
              keyboardType="decimal-pad"
              ltr
              error={field('subscription_fee')}
              isDisabled={isDisabled}
            />
            <CheckBox label={ar.subscriberForm.chargeFee} checked={draft.charge_subscription_fee} onChange={(charge_subscription_fee) => onChange({ charge_subscription_fee })} isDisabled={isDisabled} />
          </Stack>
        )}
      </Section>

      <Section>
        <TextInputField label={ar.subscriberForm.notes} value={draft.notes} onChangeText={(notes) => onChange({ notes })} error={field('notes')} isDisabled={isDisabled} multiline />
      </Section>
    </Stack>
  );
}

/** The meter box, found as the user types (GET /meter-boxes/options), as on the website. */
function MeterBoxPicker({
  value,
  branchId,
  onChange,
  error,
  isDisabled,
}: {
  value: SubscriberDraft['meter_box'];
  branchId: number | null;
  onChange: (box: SubscriberDraft['meter_box']) => void;
  error: string | null;
  isDisabled: boolean;
}) {
  const [searching, setSearching] = useState(value === null);
  const [search, setSearch] = useState('');
  const term = useDebounced(search.trim(), 300);
  const results = useQuery({
    queryKey: ['meter-box-options', term, branchId],
    queryFn: ({ signal }) => admin.meterBoxOptions(appApi(), { search: term, ...(branchId ? { branch_id: branchId } : {}) }, signal),
    enabled: searching && term !== '',
  });

  if (!searching && value) {
    return (
      <Stack gap="medium">
        <ListRow title={value.label} />
        {error ? <Notice tone="bad" title={error} /> : null}
        {isDisabled ? null : (
          <>
            <QuietKey onPress={() => setSearching(true)}>{ar.subscriberForm.changeBox}</QuietKey>
            <QuietKey
              onPress={() => {
                onChange(null);
                setSearching(true);
              }}
            >
              {ar.subscriberForm.removeBox}
            </QuietKey>
          </>
        )}
      </Stack>
    );
  }

  return (
    <Stack gap="medium">
      <SearchInput label={ar.subscriberForm.meterBoxSearch} value={search} onChange={setSearch} />
      {error ? <Notice tone="bad" title={error} /> : null}
      {results.data?.data.map((box) => (
        <ListRow
          key={box.id}
          title={box.label}
          detail={box.hint || null}
          onPress={
            isDisabled
              ? undefined
              : () => {
                  onChange({ id: box.id, label: box.label });
                  setSearching(false);
                  setSearch('');
                }
          }
        />
      ))}
      {results.data && results.data.data.length === 0 ? <BodyText>{ar.subscriberForm.meterBoxNone}</BodyText> : null}
      {results.data?.has_more ? <BodyText>{ar.subscriberForm.meterBoxMore}</BodyText> : null}
    </Stack>
  );
}
