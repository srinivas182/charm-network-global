import { cn } from '@/lib/utils';
import { Award, BookOpen, Globe, HandHeart, Heart, Repeat, Trophy } from 'lucide-react';

const ICONS = { book: BookOpen, repeat: Repeat, trophy: Trophy, heart: Heart, globe: Globe, hands: HandHeart, award: Award } as const;

/** A round badge medallion. */
export default function BadgeIcon({ icon, className, muted }: { icon: string; className?: string; muted?: boolean }) {
    const Icon = ICONS[icon as keyof typeof ICONS] ?? Award;

    return (
        <span
            className={cn(
                'flex size-11 shrink-0 items-center justify-center rounded-full ring-4',
                muted ? 'bg-muted text-muted-foreground ring-muted/50' : 'bg-amber-100 text-amber-700 ring-amber-50',
                className,
            )}
        >
            <Icon className="size-5" aria-hidden />
        </span>
    );
}
