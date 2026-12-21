/** Sprint 24b · Countdown for a held commission: whole days left (rounded up) and how far through the hold it is. */
export interface ReleaseCountdown {
    held: boolean;
    daysLeft: number;
    progress: number; // 0..1
}

export function releaseCountdown(earnedAt: string, releaseAt: string, now: Date = new Date()): ReleaseCountdown {
    const start = new Date(earnedAt).getTime();
    const end = new Date(releaseAt).getTime();
    const t = now.getTime();

    if (!Number.isFinite(end) || t >= end) {
        return { held: false, daysLeft: 0, progress: 1 };
    }

    const span = Math.max(1, end - (Number.isFinite(start) ? start : end));
    const progress = Math.min(1, Math.max(0, (t - (end - span)) / span));

    return { held: true, daysLeft: Math.max(1, Math.ceil((end - t) / 86_400_000)), progress };
}
