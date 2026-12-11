import { __ } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { Toaster, toast } from 'sonner';

/** Flash keys that are not sentences, mapped to what the person should read. */
const KEYS: Record<string, string> = {
    'verification-link-sent': 'Verification email sent.',
    'code-sent': 'Code sent.',
    'profile-updated': 'Saved.',
    'password-updated': 'Password changed.',
};

function messageFor(status: string | null | undefined): string | null {
    if (!status) return 'Saved.';
    if (status.startsWith('wait:')) return null; // the page shows its own countdown
    if (KEYS[status]) return KEYS[status];
    return status.includes(' ') ? status : 'Saved.';
}

/**
 * Feedback for every action on the platform: after any form or button that changes something
 * (any non-GET visit) a toast says it worked or why it did not. Pages keep their own inline messages.
 */
export default function ActionFeedback() {
    useEffect(() => {
        let current = 'get';

        const offStart = router.on('start', (event) => {
            current = String(event.detail.visit.method).toLowerCase();
        });

        const offSuccess = router.on('success', (event) => {
            if (current === 'get') return;
            const flash = (event.detail.page.props as { flash?: { status?: string | null } }).flash;
            const message = messageFor(flash?.status);
            if (message) {
                // A status that reports a failure (e.g. "Not connected: …") is shown as an error, not a success.
                if (/^(Not connected|Failed|Could not|Not saved)\b/.test(message)) toast.error(__(message));
                else toast.success(__(message));
            }
        });

        const offError = router.on('error', () => {
            toast.error(__('Not saved. Please check the highlighted fields.'));
        });

        const offInvalid = router.on('invalid', (event) => {
            const status = event.detail.response.status;
            event.preventDefault();
            if (status === 419) {
                toast.error(__('Your session expired. Refresh the page and try again.'));
            } else if (status === 429) {
                toast.error(__('Too many attempts. Please wait a minute and try again.'));
            } else if (status === 403) {
                toast.error(__('You do not have permission to do that.'));
            } else {
                toast.error(__('Something went wrong. Please try again; if it keeps happening, contact support.'));
            }
        });

        const offException = router.on('exception', () => {
            toast.error(__('Could not reach the server. Check your connection and try again.'));
        });

        return () => {
            offStart();
            offSuccess();
            offError();
            offInvalid();
            offException();
        };
    }, []);

    return <Toaster position="top-center" offset={72} mobileOffset={64} richColors closeButton duration={4000} />;
}
