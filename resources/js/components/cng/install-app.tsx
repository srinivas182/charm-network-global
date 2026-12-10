import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { __ } from '@/lib/i18n';
import { canPromptInstall, isInstalled, isIos, onInstallChange, promptInstall } from '@/lib/pwa';
import { Smartphone, X } from 'lucide-react';
import { useEffect, useState } from 'react';

const DISMISS_KEY = 'cng.install.dismissed';

function dismissed(): boolean {
    try {
        return localStorage.getItem(DISMISS_KEY) === '1';
    } catch {
        return false;
    }
}

/** "Add CNG to your home screen": the browser's install prompt, or the Share → Add to Home Screen steps on iPhone. */
export default function InstallApp() {
    const [, setTick] = useState(0);
    const [hidden, setHidden] = useState(true);

    useEffect(() => {
        setHidden(isInstalled() || dismissed());

        return onInstallChange(() => setTick((t) => t + 1));
    }, []);

    const ios = isIos();

    if (hidden || (!canPromptInstall() && !ios)) {
        return null;
    }

    const close = () => {
        try {
            localStorage.setItem(DISMISS_KEY, '1');
        } catch {
            /* private mode: just hide for now */
        }
        setHidden(true);
    };

    return (
        <Card className="border-emerald-200 bg-emerald-50">
            <CardContent className="flex flex-wrap items-center gap-3 py-3">
                <Smartphone className="size-6 shrink-0 text-emerald-800" aria-hidden />
                <div className="min-w-0 flex-1 text-sm text-emerald-950">
                    <p className="font-semibold">{__('Add CNG to your home screen')}</p>
                    <p>
                        {ios
                            ? __('In Safari, tap the Share button, then "Add to Home Screen". It opens full screen and can send you notifications.')
                            : __('Open it like an app, full screen, and get phone notifications. No app store needed.')}
                    </p>
                </div>
                {!ios && (
                    <Button className="min-h-11 bg-[#0F7B6C] hover:bg-[#0c6a5d]" onClick={() => promptInstall()}>
                        {__('Install')}
                    </Button>
                )}
                <Button variant="ghost" size="icon" className="size-11" onClick={close} aria-label={__('Hide this')}>
                    <X className="size-4" aria-hidden />
                </Button>
            </CardContent>
        </Card>
    );
}
