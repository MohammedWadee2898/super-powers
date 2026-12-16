<!DOCTYPE html>
<html lang="ar" dir="rtl">
<body style="font-family: Tahoma, Arial, sans-serif; color: #14213D; line-height: 1.8;">
    <h2>ملخص يوم <bdi dir="ltr">{{ $day }}</bdi></h2>

    <h3>طلبات جديدة ({{ count($summary['new_requests']) }})</h3>
    @forelse ($summary['new_requests'] as $request)
        <div>• {{ $request['company'] }}</div>
    @empty
        <div>لا شيء.</div>
    @endforelse

    <h3>تنتهي هذا الأسبوع ({{ count($summary['ending']) }})</h3>
    @forelse ($summary['ending'] as $company)
        <div>• {{ $company['name'] }} (<bdi dir="ltr">{{ $company['id'] }}</bdi>) — <bdi dir="ltr">{{ $company['ends_on'] }}</bdi></div>
    @empty
        <div>لا شيء.</div>
    @endforelse

    <h3>أُوقفت اليوم</h3>
    <div>{{ $summary['suspended'] === [] ? 'لا شيء.' : implode('، ', $summary['suspended']) }}</div>

    <h3>أُرشفت اليوم</h3>
    <div>{{ $summary['archived'] === [] ? 'لا شيء.' : implode('، ', $summary['archived']) }}</div>

    <h3>التشغيل</h3>
    <div>مهام فشلت خلال 24 ساعة: <bdi dir="ltr">{{ $summary['failed_jobs'] }}</bdi></div>
    <div>آخر نسخة احتياطية:
        @if ($summary['backup']['at'] === null)
            لم تُسجَّل بعد.
        @else
            <bdi dir="ltr">{{ $summary['backup']['at'] }}</bdi> — {{ $summary['backup']['ok'] ? 'نجحت' : 'فشلت' }}
        @endif
    </div>
    <p>— Super Powers</p>
</body>
</html>
