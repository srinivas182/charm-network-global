import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';
import { __ } from '@/lib/i18n';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Camera, LoaderCircle, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';

/**
 * Tester round 24 Dec · profile picture for members and staff. The server crops it square and
 * removes hidden data (such as location); it shows in the sidebar and on team tree cards.
 */
export default function ProfilePhoto() {
    const { auth, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const getInitials = useInitials();
    const input = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);

    const upload = (file: File | undefined) => {
        if (!file) return;
        setBusy(true);
        router.post(route('profile.photo'), { photo: file }, { forceFormData: true, preserveScroll: true, onFinish: () => setBusy(false) });
    };

    return (
        <div className="space-y-4">
            <HeadingSmall
                title={__('Profile picture')}
                description={__('Shown to signed-in people only: your team tree card and the menu. JPG, PNG, or WebP, at least 200 × 200 pixels.')}
            />
            <div className="flex flex-wrap items-center gap-4">
                <span className="grid size-20 shrink-0 place-items-center overflow-hidden rounded-full bg-gradient-to-br from-[#990000] to-[#5c0000] text-2xl font-bold text-white ring-2 ring-[#990000]/20">
                    {auth.user.avatar ? (
                        <img src={auth.user.avatar} alt={__('Your profile picture')} className="size-full object-cover" />
                    ) : (
                        getInitials(auth.user.name)
                    )}
                </span>
                <input
                    ref={input}
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    className="hidden"
                    aria-label={__('Choose a profile picture')}
                    onChange={(e) => {
                        upload(e.target.files?.[0]);
                        e.target.value = '';
                    }}
                />
                <div className="flex flex-wrap gap-2">
                    <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => input.current?.click()}>
                        {busy ? <LoaderCircle className="animate-spin" /> : <Camera />}
                        {auth.user.avatar ? __('Change picture') : __('Add a picture')}
                    </Button>
                    {auth.user.avatar && (
                        <Button
                            type="button"
                            variant="ghost"
                            className="min-h-11"
                            disabled={busy}
                            onClick={() => router.delete(route('profile.photo.destroy'), { preserveScroll: true })}
                        >
                            <Trash2 /> {__('Remove')}
                        </Button>
                    )}
                </div>
            </div>
            <InputError message={errors.photo} />
        </div>
    );
}
