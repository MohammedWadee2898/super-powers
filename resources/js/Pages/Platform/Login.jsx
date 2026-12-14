import '../../../css/platform.css';
import { Alert, Button, FieldError, Input, Label, Spinner, TextField } from '@heroui/react';
import { Form, Head, usePage } from '@inertiajs/react';
import PlatformLogo from '@/Components/Landing/PlatformLogo';
import { CheckBox } from '@/Components/UI';
import { useState } from 'react';

/** The platform panel's sign-in: a Super Powers account's email and password, apart from every company's sign-in. */
export default function PlatformLogin() {
    const { platform } = usePage().props;
    const [remember, setRemember] = useState(false);

    return (
        <div className="sp-panel sp-panel-login" dir="rtl">
            <Head title={`تسجيل الدخول — ${platform.nameEnglish}`} />
            <div className="sp-card">
                <PlatformLogo platform={platform} className="sp-panel-logo" />
                <h1 className="mb-4 text-2xl font-extrabold">لوحة المنصة</h1>
                <Form action="/panel/login" method="post" disableWhileProcessing resetOnError={['password']} data-errors-inline className="space-y-4">
                    {({ errors, processing }) => (
                        <>
                            {errors.email && (
                                <Alert status="danger">
                                    <Alert.Indicator />
                                    <Alert.Content>
                                        <Alert.Title>لم يتم الدخول</Alert.Title>
                                        <Alert.Description>{errors.email}</Alert.Description>
                                    </Alert.Content>
                                </Alert>
                            )}
                            <TextField name="email" type="email" autoComplete="username" isRequired>
                                <Label>البريد الإلكتروني</Label>
                                <Input dir="ltr" autoFocus />
                            </TextField>
                            <TextField name="password" type="password" autoComplete="current-password" isRequired isInvalid={Boolean(errors.password)}>
                                <Label>كلمة المرور</Label>
                                <Input dir="ltr" />
                                <FieldError>{errors.password}</FieldError>
                            </TextField>
                            <CheckBox name="remember" value="1" checked={remember} onChange={(event) => setRemember(event.target.checked)}>
                                تذكّرني على هذا الجهاز
                            </CheckBox>
                            <Button type="submit" size="lg" fullWidth isPending={processing}>
                                {processing ? <><Spinner size="sm" color="current" />جارٍ الدخول</> : 'تسجيل الدخول'}
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </div>
    );
}

PlatformLogin.layout = (page) => page;
