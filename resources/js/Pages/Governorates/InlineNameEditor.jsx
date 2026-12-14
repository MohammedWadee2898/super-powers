import { Button, Input } from '@heroui/react';
import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';

/**
 * A name typed in place of a list row — adding a new record or renaming
 * one. `request` is `{ method, url, data }` without the name; the name is
 * merged in on save. Enter saves, Escape cancels; the server's validation
 * message (e.g. the name is taken) shows inline. `onMore`, when given,
 * opens the full form for the fields this row can't edit.
 */
export default function InlineNameEditor({ initialName = '', placeholder, request, onDone, onMore }) {
    const [name, setName] = useState(initialName);
    const [error, setError] = useState(null);
    const [processing, setProcessing] = useState(false);
    const inputRef = useRef(null);

    useEffect(() => {
        inputRef.current?.focus();
        inputRef.current?.select();
    }, []);

    function save() {
        const trimmed = name.trim();

        if (!trimmed) {
            setError('اكتب الاسم');
            inputRef.current?.focus();
            return;
        }

        if (trimmed === initialName) {
            onDone();
            return;
        }

        router.visit(request.url, {
            method: request.method,
            data: { ...request.data, name: trimmed },
            preserveState: true,
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => onDone(),
            onError: (errors) => {
                setError(errors.name ?? Object.values(errors)[0] ?? 'تعذّر الحفظ');
                inputRef.current?.focus();
            },
        });
    }

    function onKeyDown(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            save();
        }
        if (event.key === 'Escape') {
            onDone();
        }
    }

    return (
        <div className="my-1 rounded-control border-[1.5px] border-gray-900 bg-surface p-2">
            <div className="flex items-center gap-2">
                <Input
                    ref={inputRef}
                    value={name}
                    onChange={(event) => {
                        setName(event.target.value);
                        setError(null);
                    }}
                    onKeyDown={onKeyDown}
                    placeholder={placeholder}
                    aria-label={placeholder}
                    aria-invalid={Boolean(error)}
                    className="min-w-0 flex-1 border-0 bg-transparent px-2 py-1 text-sm font-semibold text-gray-900 focus:ring-0"
                />
                <Button data-raw="" variant="ghost"
                    onClick={save}
                    isDisabled={processing}
                    className="h-8 rounded-lg bg-gray-900 px-3 text-xs font-bold text-surface transition hover:bg-gray-800 disabled:opacity-60"
                >
                    حفظ
                </Button>
                <Button data-raw="" variant="ghost"
                    onClick={onDone}
                    className="h-8 rounded-lg bg-gray-100 px-3 text-xs font-bold text-gray-700 transition hover:bg-gray-200"
                >
                    إلغاء
                </Button>
            </div>
            {(error || onMore) && (
                <div className="flex items-center gap-2 px-2 pt-1">
                    {error && <p className="text-xs text-danger-600 dark:text-danger-400">{error}</p>}
                    {onMore && (
                        <Button data-raw="" variant="ghost" onClick={onMore} className="ms-auto text-[13.5px] font-semibold text-gray-700 hover:text-brand-600">
                            تعديل كامل…
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}
