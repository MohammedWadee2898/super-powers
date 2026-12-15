import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import FormModal from '@/Components/Form/FormModal';
import FormField from '@/Components/Form/FormField';
import FormSection from '@/Components/Form/FormSection';
import FormPreview, { countFilled } from '@/Components/Form/FormPreview';
import Icon from '@/Components/UI/Icon';
import DataTableToolbar from '@/Components/DataTable/DataTableToolbar';
import RowActionsMenu from '@/Components/DataTable/RowActionsMenu';
import Pagination from '@/Components/DataTable/Pagination';
import { PAYMENT_KINDS, PaymentKindIcon, bankKind } from '@/Components/Finance/Banks';
import SettingRow from '@/Components/Form/SettingRow';
import InputError from '@/Components/UI/InputError';
import { SettingsHeading } from '@/Components/Settings/SettingsKit';
import { AddKey, ListBody, ListCell, ListColumn, ListHeader, ListRow, ListTable, SegmentedChoice, StatusPill, Switch, TextInput } from '@/Components/UI';

function BankModal({ bank, storeUrl, onClose }) {
    const form = useForm({ name: bank?.name ?? '', kind: bank?.kind ?? 'bank', is_receiver: bank?.is_receiver ?? true, is_sender: bank?.is_sender ?? true, is_active: bank?.is_active ?? true, _method: bank ? 'put' : 'post' });
    // A new one's kind follows its name (bankKind) until the kind is chosen; a saved one keeps its own.
    const [kindChosen, setKindChosen] = useState(Boolean(bank));
    const setName = (name) => form.setData((data) => ({ ...data, name, kind: kindChosen ? data.kind : bankKind(name) }));
    const resourceForm = { ...form, isEdit: Boolean(bank), save: (options) => form.post(bank?.updateUrl ?? storeUrl, options) };

    return <FormModal show onClose={onClose} form={resourceForm} title={bank ? 'تعديل البنك' : 'إضافة بنك أو محفظة'} icon="bank" maxWidth="3xl">
        <div className="space-y-6">
            <FormPreview avatar={<Icon name={PAYMENT_KINDS[form.data.kind].icon} className="h-6 w-6 text-white/70" />} dotClass={form.data.is_active ? 'bg-emerald-500' : 'bg-gray-400'} title={form.data.name.trim() || 'بنك أو محفظة جديدة'} chips={[form.data.is_receiver && 'البنك المستلم', form.data.is_sender && 'البنك المرسل', form.data.is_active ? 'نشط' : 'غير نشط'].filter(Boolean)} filled={countFilled(form.data, ['name'])} total={1} />
            <FormSection icon="bank" title="بيانات البنك أو المحفظة" description="الاسم الذي يظهر عند تسجيل الدفعة، بجانب أيقونة البنك أو المحفظة" columns={1}>
                <FormField id="bank-name" label="الاسم" required error={form.errors.name}><TextInput name="name" required maxLength={255} className="w-full" value={form.data.name} onChange={(event) => setName(event.target.value)} /></FormField>
                <FormField id="bank-kind" label="النوع" hint="يحدد الأيقونة التي تظهر بجانب الاسم." error={form.errors.kind}>
                    <SegmentedChoice label="النوع" value={form.data.kind} onChange={(kind) => { setKindChosen(true); form.setData('kind', kind); }} options={[
                        { value: 'bank', label: <><Icon name={PAYMENT_KINDS.bank.icon} className="h-4 w-4" />بنك</> },
                        { value: 'wallet', label: <><Icon name={PAYMENT_KINDS.wallet.icon} className="h-4 w-4" />محفظة إلكترونية</> },
                    ]} />
                </FormField>
            </FormSection>
            <FormSection icon="card" title="الاستخدام والحالة" description="أين يُعرض هذا البنك وهل هو متاح الآن" columns={1}>
                <div>
                    <SettingRow title="البنك المستلم" description="متاح لاستلام دفعات المشتركين">
                        <Switch id="bank-receiver" checked={form.data.is_receiver} onChange={(value) => form.setData('is_receiver', value)} ariaLabel="متاح لاستلام دفعات المشتركين" />
                    </SettingRow>
                    <InputError message={form.errors.is_receiver} className="mt-1" />
                </div>
                <div>
                    <SettingRow title="البنك المرسل" description="متاح كبنك مرسل">
                        <Switch id="bank-sender" checked={form.data.is_sender} onChange={(value) => form.setData('is_sender', value)} ariaLabel="متاح كبنك مرسل" />
                    </SettingRow>
                    <InputError message={form.errors.is_sender} className="mt-1" />
                </div>
                <div>
                    <SettingRow title="الحالة" description="نشط ويظهر عند تسجيل دفعة جديدة">
                        <Switch id="bank-active" checked={form.data.is_active} onChange={(value) => form.setData('is_active', value)} ariaLabel="نشط ويظهر عند تسجيل دفعة جديدة" />
                    </SettingRow>
                    <InputError message={form.errors.is_active} className="mt-1" />
                </div>
            </FormSection>
        </div>
    </FormModal>;
}

export default function BanksSection({ banks, storeUrl }) {
    const [editing, setEditing] = useState(null);
    const [creating, setCreating] = useState(false);
    const [search, setSearch] = useState('');
    const [perPage, setPerPage] = useState(15);
    const [page, setPage] = useState(1);
    const filtered = banks.filter((bank) => bank.name.includes(search.trim()));
    const lastPage = Math.max(1, Math.ceil(filtered.length / perPage));
    const currentPage = Math.min(page, lastPage);
    const shown = filtered.slice((currentPage - 1) * perPage, currentPage * perPage);
    const meta = { current_page: currentPage, last_page: lastPage, from: (currentPage - 1) * perPage + 1, to: Math.min(currentPage * perPage, filtered.length), total: filtered.length };

    return <section aria-labelledby="payment-banks-title" className="space-y-4">
        <SettingsHeading id="payment-banks-title" icon="bank" tone="split" title="البنوك والمحافظ" description="البنوك والمحافظ التي تُستلم بها دفعات المشتركين أو تُرسل منها." action={<AddKey onClick={() => setCreating(true)}>إضافة بنك أو محفظة</AddKey>} />
        <DataTableToolbar search={search} onSearchChange={(value) => { setSearch(value); setPage(1); }} perPage={perPage} onPerPageChange={(value) => { setPerPage(value); setPage(1); }} placeholder="ابحث باسم البنك أو المحفظة" total={filtered.length} printable={false} />
        <div className="data-table-container"><ListTable aria-label="البنوك والمحافظ" className="data-table w-full text-start text-sm">
            <ListHeader><ListColumn id="name" isRowHeader>البنك أو المحفظة</ListColumn><ListColumn id="usage">الاستخدام</ListColumn><ListColumn id="status">الحالة</ListColumn><ListColumn actions /></ListHeader>
            <ListBody empty={<span className="text-gray-500">لا توجد بنوك مطابقة.</span>}>{shown.map((bank) => <ListRow key={bank.id} id={bank.id}>
                <ListCell><div className="flex items-center gap-3"><PaymentKindIcon kind={bank.kind} /><span className="min-w-0"><b className="block font-semibold text-gray-900">{bank.name}</b><small className="block text-xs text-gray-500">{PAYMENT_KINDS[bank.kind].label}</small></span></div></ListCell>
                <ListCell className="text-gray-600">{[bank.is_receiver && 'استلام', bank.is_sender && 'إرسال'].filter(Boolean).join(' و')}</ListCell>
                <ListCell><StatusPill label={bank.is_active ? 'نشط' : 'غير نشط'} tone={bank.is_active ? 'green' : 'gray'} /></ListCell>
                <ListCell><RowActionsMenu onEdit={() => setEditing(bank)} /></ListCell>
            </ListRow>)}</ListBody>
        </ListTable></div>
        <Pagination meta={meta} onPageChange={setPage} />
        {(creating || editing) && <BankModal key={editing?.id ?? 'new'} bank={editing} storeUrl={storeUrl} onClose={() => { setCreating(false); setEditing(null); }} />}
    </section>;
}
