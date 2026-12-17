import FormModal from '@/Components/Form/FormModal';
import { useResourceForm } from '@/hooks/useResourceForm';
import UserForm, { presetTransform, userFormData } from './UserForm';

export default function UserModal({ show, onClose, user, branches, canChooseBranch, canCreateUserType, userTypeOptions, typePresets = {}, visitOptions }) {
    const form = useResourceForm('/users', user, userFormData(user));
    form.transform(presetTransform(typePresets));

    return (
        <FormModal show={show} onClose={onClose} form={form} title={form.isEdit ? 'تعديل المستخدم' : 'إنشاء مستخدم'} icon="user" maxWidth="3xl" visitOptions={visitOptions}>
            <UserForm
                data={form.data}
                setData={form.setData}
                errors={form.errors}
                isEdit={form.isEdit}
                canUpdatePassword={user?.canUpdatePassword}
                userTypeOptions={userTypeOptions}
                typePresets={typePresets}
                canCreateUserType={canCreateUserType}
                branches={branches}
                canChooseBranch={canChooseBranch}
            />
        </FormModal>
    );
}
