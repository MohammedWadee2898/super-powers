import FormPage from '@/Components/Form/FormPage';
import { useResourceForm } from '@/hooks/useResourceForm';
import UserForm, { userFormData } from './UserForm';
import UserPresetSection from './UserPresetSection';

export default function Edit({ user, branches, canChooseBranch, canCreateUserType, userTypeOptions, presetOptions = [], typePreset = null, presetRemovals = {} }) {
    const form = useResourceForm('/users', user, userFormData(user));

    return (
        <FormPage title="تعديل المستخدم" form={form} cancelHref="/users" widthClass="max-w-4xl">
            <UserForm
                data={form.data}
                setData={form.setData}
                errors={form.errors}
                isEdit={form.isEdit}
                canUpdatePassword={user.canUpdatePassword}
                userTypeOptions={userTypeOptions}
                canCreateUserType={canCreateUserType}
                branches={branches}
                canChooseBranch={canChooseBranch}
            />
            <div className="mt-6">
                <UserPresetSection userId={user.id} presets={presetOptions} typePreset={typePreset} removals={presetRemovals} />
            </div>
        </FormPage>
    );
}
