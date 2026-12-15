import path from 'node:path';

export function relevantFile(file) {
    const normalized = file.replaceAll('\\', '/').replace(/^\.\//, '');
    if (path.posix.isAbsolute(normalized) || /^[a-z]:/i.test(normalized) || normalized.split('/').includes('..')) return false;
    if (/(^|\/)(?:\.env(?:\..*)?|auth\.json|key\.properties|.*\.(?:jks|keystore|pem|key))$/i.test(normalized)) return false;
    if (/^(?:bootstrap\/cache\/|apps\/mobile\/(?:node_modules|android|ios|\.expo|dist)\/)/.test(normalized)) return false;
    if (!/\.(?:php|jsx?|tsx?|mjs|cjs|css|json|ya?ml|xml|lock|md)$/.test(normalized)) return false;
    return /^(?:(?:app|bootstrap|config|database|routes|resources|tests|\.github|\.claude\/automation)\/|\.claude\/settings\.json$|apps\/mobile\/(?:app|src|__tests__)\/|apps\/mobile\/(?:package(?:-lock)?\.json|app\.config\.ts|global\.css|(?:metro|jest|eslint)\.config\.js|tsconfig\.json)$|(?:composer\.(?:json|lock)|package(?:-lock)?\.json|phpunit\.xml|vite\.config\.js|tailwind\.config\.js)$)/.test(normalized);
}

export function planChecks({ full = false, scope = 'all', files = [], existingFiles = files }) {
    const changed = [...new Set(files.map((file) => file.replaceAll('\\', '/')).filter(relevantFile))];
    const steps = [];
    const add = (name, command, args, cwd = '.', testing = false) => steps.push({ name, command, args, cwd, testing });
    const web = scope !== 'mobile';
    const mobile = scope !== 'web';
    const backend = changed.filter((file) => /\.php$/.test(file) && !file.startsWith('resources/'));
    if (web) {
        for (const file of backend.filter((file) => existingFiles.includes(file))) add(`PHP syntax: ${file}`, 'php', ['-l', file]);
        if (full) {
            add('Composer configuration', 'composer', ['validate', '--no-check-publish', '--no-interaction']);
            add('Website PHP tests', 'php', ['artisan', 'test', '--compact'], '.', true);
        } else if (backend.length) {
            const tests = new Set(backend.filter((file) => /^tests\/.*Test\.php$/.test(file) && existingFiles.includes(file)));
            for (const file of backend) {
                if (/(?:Controllers\/ReportController|Support\/ReportDetails)\.php$/.test(file)) tests.add('tests/Feature/BranchReportTest.php');
                if (/MeterReading(?:Adjustment)?Controller|Concerns\/(?:FiltersReadingSheet|ApprovesCorrectedReadings)\.php|Models\/MeterReading\.php/.test(file)) tests.add('tests/Feature/MeterReadings');
                if (/(?:ReadingCycle|ReadingAssignment|PaperSheet|ReadingPrint|PrintSelection)/.test(file)) tests.add('tests/Feature/ReadingPrintCustomizationTest.php');
                if (/Middleware|Policies\/|Auth\//.test(file)) tests.add('tests/Feature/Auth');
            }
            if (!tests.size) tests.add('tests/Feature/PageLoadingPerformanceTest.php');
            add('Affected PHP regression tests', 'php', ['artisan', 'test', '--compact', ...tests], '.', true);
        }
        if (full || changed.some((file) => /^(resources\/|tests\/Unit\/.*\.js$|\.claude\/(?:automation\/|settings\.json)|package|vite\.|tailwind\.)/.test(file))) {
            add('Website JavaScript and loading regressions', 'npm', ['test']);
        }
        if (full) add('Website production build', 'npm', ['run', 'build']);
    }
    // The mobile app (apps/mobile, Expo): its types, lint and Jest tests. Its APK is built by .github/workflows/mobile-release.yml.
    if (mobile && (full || changed.some((file) => file.startsWith('apps/mobile/')))) {
        add('Mobile app types', 'npm', ['run', 'typecheck'], 'apps/mobile');
        add('Mobile app lint', 'npm', ['run', 'lint'], 'apps/mobile');
        add('Mobile app tests', 'npm', ['test', '--', '--ci'], 'apps/mobile', true);
    }
    return steps;
}
