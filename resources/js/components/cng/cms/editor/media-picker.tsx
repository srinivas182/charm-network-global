import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { ImagePlus, Loader2, Upload, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { type MediaItem } from '../types';

function csrf(): string {
    return (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
}

/** Uploads one picture to the library (re-encoded on the server) and returns it. */
export async function uploadPicture(file: File): Promise<MediaItem> {
    const body = new FormData();
    body.append('file', file);
    const res = await fetch('/admin/website/media', {
        method: 'POST',
        body,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
        credentials: 'same-origin',
    });
    const json = (await res.json().catch(() => ({}))) as { media?: MediaItem; message?: string; errors?: Record<string, string[]> };
    if (!res.ok || !json.media) {
        throw new Error(json.errors?.file?.[0] ?? json.message ?? 'The picture could not be uploaded.');
    }
    return json.media;
}

interface Props {
    value: string;
    onChange: (url: string) => void;
    library: MediaItem[];
    onUploaded: (m: MediaItem) => void;
    label?: string;
}

/** A picture field: shows the chosen picture, and opens the library to pick or upload another. */
export default function MediaPicker({ value, onChange, library, onUploaded, label = 'Picture' }: Props) {
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const input = useRef<HTMLInputElement>(null);

    const upload = async (file: File | undefined) => {
        if (!file) return;
        setBusy(true);
        try {
            const media = await uploadPicture(file);
            onUploaded(media);
            onChange(media.url);
            setOpen(false);
            toast.success('Picture added.');
        } catch (e) {
            toast.error((e as Error).message);
        } finally {
            setBusy(false);
            if (input.current) input.current.value = '';
        }
    };

    return (
        <div>
            {value ? (
                <div className="group relative overflow-hidden rounded-md border">
                    <img src={value} alt="" className="aspect-[16/9] w-full object-cover" />
                    <div className="absolute inset-x-0 bottom-0 flex gap-2 bg-gradient-to-t from-black/70 to-transparent p-2 opacity-100 sm:opacity-0 sm:group-hover:opacity-100">
                        <Button type="button" size="sm" variant="secondary" onClick={() => setOpen(true)}>
                            Change
                        </Button>
                        <Button type="button" size="sm" variant="secondary" onClick={() => onChange('')}>
                            <X /> Remove
                        </Button>
                    </div>
                </div>
            ) : (
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    className="text-muted-foreground hover:border-primary hover:text-foreground flex aspect-[16/9] w-full flex-col items-center justify-center gap-2 rounded-md border border-dashed text-sm"
                >
                    <ImagePlus className="size-6" aria-hidden="true" />
                    Choose {label.toLowerCase()}
                </button>
            )}

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[85svh] overflow-y-auto sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>Picture library</DialogTitle>
                        <DialogDescription>Pick a picture or upload a new one (JPG, PNG, WebP, or GIF, up to 15 MB).</DialogDescription>
                    </DialogHeader>
                    <div>
                        <input
                            ref={input}
                            type="file"
                            accept="image/jpeg,image/png,image/webp,image/gif"
                            className="hidden"
                            onChange={(e) => upload(e.target.files?.[0])}
                        />
                        <Button type="button" onClick={() => input.current?.click()} disabled={busy}>
                            {busy ? <Loader2 className="animate-spin" /> : <Upload />} Upload a picture
                        </Button>
                    </div>
                    {library.length === 0 ? (
                        <p className="text-muted-foreground py-8 text-center text-sm">No pictures yet. Upload the first one.</p>
                    ) : (
                        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4">
                            {library.map((m) => (
                                <li key={m.id}>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            onChange(m.url);
                                            setOpen(false);
                                        }}
                                        className={cn(
                                            'hover:ring-primary block w-full overflow-hidden rounded-md ring-2 ring-transparent',
                                            m.url === value && 'ring-primary',
                                        )}
                                    >
                                        <img src={m.url} alt={m.alt} loading="lazy" className="aspect-square w-full object-cover" />
                                    </button>
                                    <p className="text-muted-foreground mt-1 truncate text-xs" title={m.name}>
                                        {m.name}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    )}
                </DialogContent>
            </Dialog>
        </div>
    );
}
