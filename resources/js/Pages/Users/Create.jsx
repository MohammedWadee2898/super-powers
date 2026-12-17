import FormPage from '@/Components/Form/FormPage';
import { useResourceForm } from '@/hooks/useResourceForm';
import UserForm, { userFormData } from './UserForm';

export default function Create({ branches, canChooseBranch, canCreateUserType, userTypeOptions, typePresets = {} }) {
    const form = useResourceForm('/users', null, userFormData(null));

    return (
        <FormPage title="إنشاء مستخدم" form={form} cancelHref="/users" widthClass="max-w-4xl">
            <UserForm
                data={form.data}
                setData={form.setData}
                errors={form.errors}
                isEdit={form.isEdit}
                userTypeOptions={userTypeOptions}
                typePresets={typePresets}
                canCreateUserType={canCreateUserType}
                branches={branches}
                canChooseBranch={canChooseBranch}
            />
        </FormPage>
    );
}
