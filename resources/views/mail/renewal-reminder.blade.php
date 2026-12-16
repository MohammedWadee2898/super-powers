<!DOCTYPE html>
<html lang="ar" dir="rtl">
<body style="font-family: Tahoma, Arial, sans-serif; color: #14213D; line-height: 1.8;">
    <p>مرحباً {{ $companyName }}،</p>
    <p>
        {{ $subscription['on_trial'] ? 'تنتهي الفترة التجريبية' : 'ينتهي اشتراككم' }} في Super Powers يوم
        <bdi dir="ltr">{{ $subscription['ends_on'] }}</bdi>
        ({{ $when }}).
    </p>
    <p>للتجديد تواصلوا مع إدارة المنصة وأرسلوا إثبات الدفع (تحويل بنكي أو محفظة)، فيُمدَّد الاشتراك فور تسجيل الدفعة.</p>
    <p>بعد تاريخ الانتهاء تعمل الشركة فترة سماح حتى <bdi dir="ltr">{{ $subscription['grace_ends_on'] }}</bdi>، ثم يُوقَف الحساب وتبقى بياناته محفوظة.</p>
    <p>— Super Powers</p>
</body>
</html>
