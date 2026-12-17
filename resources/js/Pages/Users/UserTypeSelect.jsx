import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { router, useHttp } from '@inertiajs/react';
import FormField from '@/Components/Form/FormField';
import Icon from '@/Components/UI/Icon';
import { PrimaryKey, SearchableSelect, SecondaryKey, TextInput } from '@/Components/UI';

export default function UserTypeSelect({ value, options, onChange, onCreated, canCreate, error }) {
    const http = useHttp({ name: '' });
    const [adding, setAdding] = useState(false);
    const [failed, setFailed] = useState(false);
    const current = useRef(true);

    const cancelSaving = useEffectEvent(() => http.cancel());

    useEffect(() => {
        current.current = true;
        return () => { current.current = false; cancelSaving(); };
    }, []);

    function startAdding(name) {
        http.setData('name', name);
        http.clearErrors();
        setFailed(false);
        setAdding(true);
    }

    async function save() {
        if (http.processing || !http.data.name.trim()) return;
        http.transform((data) => ({ name: data.name.trim() }));
        setFailed(false);
        try {
            const type = await http.post('/user-types');
            if (current.current && type) {
                onCreated({ value: type.id, label: type.name, hint: 'جديد' });
                setAdding(false);
                http.reset();
                router.reload({ only: ['userTypeOptions', 'userTypeItems', 'userForm', 'filterOptions', 'typePresets'] });
            }
        } catch (error) {
            if (current.current && error.response?.status !== 422) setFailed(true);
        }
    }

    return <div className="space-y-2">
        <FormField id="user_type_id" label="نوع المستخدم / المسمى الوظيفي" hint="للتصنيف فقط. الصلاحيات مستقلة عنه: بعد الحفظ حدّدها من صفحة الصلاحيات أو انسخ صلاحيات موظف آخر." error={error}>
            <SearchableSelect
                value={value}
                onChange={onChange}
                options={options}
                placeholder="— اختر نوع المستخدم —"
                searchPlaceholder="ابحث عن نوع المستخدم..."
                emptyLabel="لا توجد أنواع مطابقة"
                onCreate={canCreate ? startAdding : null}
                createLabel="إضافة نوع مستخدم جديد"
                portal
            />
        </FormField>
        {adding && <div role="group" aria-label="إضافة مسمى وظيفي" className="ma-inline-add">
            <FormField id="new_user_type_name" label="نوع مستخدم / مسمى وظيفي جديد" error={http.errors.name || (failed ? 'تعذّر إضافة المسمى الوظيفي. حاول مرة أخرى.' : null)}>
                <TextInput value={http.data.name} autoFocus maxLength={255} disabled={http.processing} placeholder="مثلاً: فني صيانة" className="block w-full"
                    onChange={(event) => { http.setData('name', event.target.value); http.clearErrors('name'); setFailed(false); }}
                    onKeyDown={(event) => { if (event.key === 'Enter') { event.preventDefault(); event.stopPropagation(); save(); } }} />
            </FormField>
            <div className="flex flex-wrap justify-end gap-2">
                <SecondaryKey onClick={() => setAdding(false)} disabled={http.processing}>إلغاء</SecondaryKey>
                <PrimaryKey type="button" onClick={save} disabled={http.processing || !http.data.name.trim()}><Icon name="plus" className="h-4 w-4" />{http.processing ? 'جارٍ الإضافة...' : 'إضافة واختيار المسمى'}</PrimaryKey>
            </div>
        </div>}
    </div>;
}
