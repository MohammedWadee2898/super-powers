import { usePage } from '@inertiajs/react';
import { Label, ListBox, Radio, RadioGroup, Select } from '@heroui/react';
import Icon from '@/Components/UI/Icon';

/**
 * The three kinds of payment method, each drawn with an icon from the
 * bundled set (no images): cash in the collection green, a bank transfer
 * and an e-wallet in the brand colour. A bank's own name is shown as text
 * beside its kind's icon; its kind is the company's choice (banks.kind).
 */
export const PAYMENT_KINDS = {
    cash: { icon: 'banknotes', label: 'نقد' },
    bank: { icon: 'bank', label: 'تحويل بنكي' },
    wallet: { icon: 'wallet', label: 'محفظة إلكترونية' },
};

/**
 * The kind a bank most likely is from its name (محفظة، «باي»، Pay or
 * Wallet make an e-wallet): the default for a new one, and for a name no
 * longer in the company's list.
 */
export function bankKind(name) {
    return /محفظ|باي|pay|wallet/i.test(name ?? '') ? 'wallet' : 'bank';
}

/** A payment kind's icon on a soft tile: `cash`, `bank` or `wallet`. */
export function PaymentKindIcon({ kind, className = 'h-10 w-10 rounded-xl' }) {
    const { icon, label } = PAYMENT_KINDS[kind] ?? PAYMENT_KINDS.bank;

    return (
        <span className={`gl-kind-icon flex shrink-0 items-center justify-center ${className}`} data-kind={kind} title={label}>
            <Icon name={icon} className="h-1/2 w-1/2" />
        </span>
    );
}

/** Each bank's kind by name, as the company set it (shared `paymentOptions.banks`); empty outside an Inertia page. */
function useSharedBanks() {
    try {
        return usePage().props.paymentOptions?.banks ?? [];
    } catch {
        return [];
    }
}

function useBankKinds() {
    return Object.fromEntries(useSharedBanks().map((option) => [option.name, option.kind]));
}

/** A bank's kind as the company set it, else guessed from its name. */
export function useBankKind(bank) {
    return useBankKinds()[bank] ?? bankKind(bank);
}

/** The icon of a bank or e-wallet, by its kind. */
export function BankMark({ bank, className = 'h-10 w-10 rounded-xl' }) {
    return <PaymentKindIcon kind={useBankKind(bank)} className={className} />;
}

/** The «غير محدد» choice's key: HeroUI's keys are never empty. */
const EMPTY_BANK = '__none__';

/**
 * The company's banks and e-wallets as chips on HeroUI's radio group, as
 * in the redesign: each with its mark and name, the chosen one ringed in
 * the brand colour. `name` is the field's name in the form.
 */
export function BankChips({ banks, name, label, value, onChange, isRequired = false }) {
    return (
        <RadioGroup name={name} aria-label={label} isRequired={isRequired} value={value || null} onChange={onChange} className="gl-bank-chips">
            {banks.map((bank) => (
                <Radio key={bank} value={bank} className="gl-bank-chip">
                    <Radio.Content className="gl-bank-chip-content">
                        <BankMark bank={bank} className="h-7 w-7 rounded-lg" />
                        <span>{bank}</span>
                        <Radio.Control className="sr-only"><Radio.Indicator /></Radio.Control>
                    </Radio.Content>
                </Radio>
            ))}
        </RadioGroup>
    );
}

/**
 * The sending bank or e-wallet as a drop-down: HeroUI's Select on the
 * frosted pop surface, each choice with its mark and kind, and «غير محدد»
 * first. `id` goes on its key, so a page's <label htmlFor> names it;
 * `name` keeps the choice in the form.
 */
export function BankDropdown({ banks, id, name, onChange, value }) {
    const kinds = useBankKinds();
    const selectedKind = kinds[value] ?? bankKind(value);

    return (
        <Select
            name={name}
            aria-label="البنك المرسل"
            className="gl-bank-select w-full"
            selectedKey={value ? value : EMPTY_BANK}
            onSelectionChange={(key) => onChange(key === EMPTY_BANK ? '' : String(key))}
        >
            <Label className="sr-only">البنك المرسل</Label>
            <Select.Trigger id={id} title={value ? `${value}، ${PAYMENT_KINDS[selectedKind].label}` : undefined} className="flex h-(--control-h) w-full items-center gap-2 rounded-control border border-gray-200 bg-surface px-3 text-start transition hover:border-brand-500/45 data-[open=true]:border-brand-500 data-[open=true]:ring-4 data-[open=true]:ring-brand-500/15">
                {value ? (
                    <>
                        <BankMark bank={value} className="h-7 w-7 rounded-lg" />
                        <b className="min-w-0 truncate text-[14.5px] text-gray-900">{value}</b>
                    </>
                ) : (
                    <span className="min-w-0 truncate text-sm text-gray-500">اختر البنك أو المحفظة المحوّل منها</span>
                )}
                <Select.Indicator className="ms-auto shrink-0 text-gray-400" />
            </Select.Trigger>
            <Select.Popover className="gl-choice-pop">
                <ListBox className="max-h-80 overflow-y-auto">
                    <ListBox.Item id={EMPTY_BANK} textValue="غير محدد" className="flex items-center gap-3 rounded-xl px-3 py-2">
                        <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-dashed border-gray-200 bg-gray-50 text-gray-400">
                            <Icon name="close" className="h-4 w-4" />
                        </span>
                        <span className="text-sm">غير محدد</span>
                        <ListBox.ItemIndicator />
                    </ListBox.Item>
                    {banks.map((bank) => (
                        <ListBox.Item key={bank} id={bank} textValue={bank} className="flex items-center gap-3 rounded-xl px-3 py-2">
                            <BankMark bank={bank} />
                            <span className="min-w-0">
                                <b className="block text-[14.5px] text-gray-900">{bank}</b>
                                <small className="block text-xs font-medium text-gray-500">{PAYMENT_KINDS[kinds[bank] ?? bankKind(bank)].label}</small>
                            </span>
                            <ListBox.ItemIndicator />
                        </ListBox.Item>
                    ))}
                </ListBox>
            </Select.Popover>
        </Select>
    );
}
