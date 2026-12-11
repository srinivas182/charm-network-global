import { useEffect, useRef, useState, type ReactNode } from 'react';

const DESIGN_WIDTH = 1280;

/** Shows content laid out at desktop width, scaled down to fit the panel (live, as you type). */
export default function ScaledPreview({ children, scrollTo }: { children: ReactNode; scrollTo?: string | null }) {
    const outer = useRef<HTMLDivElement>(null);
    const inner = useRef<HTMLDivElement>(null);
    const [scale, setScale] = useState(0.5);
    const [height, setHeight] = useState(0);

    useEffect(() => {
        const o = outer.current;
        const i = inner.current;
        if (!o || !i) return;
        const measure = () => {
            const s = Math.min(1, o.clientWidth / DESIGN_WIDTH);
            setScale(s);
            setHeight(i.scrollHeight * s);
        };
        const ro = new ResizeObserver(measure);
        ro.observe(o);
        ro.observe(i);
        measure();
        return () => ro.disconnect();
    }, []);

    useEffect(() => {
        if (!scrollTo || !outer.current) return;
        const el = inner.current?.querySelector(`[data-preview-block="${scrollTo}"]`) as HTMLElement | null;
        const scroller = outer.current.parentElement;
        if (el && scroller) scroller.scrollTo({ top: el.offsetTop * scale - 16, behavior: 'smooth' });
    }, [scrollTo, scale]);

    return (
        <div ref={outer} className="relative w-full overflow-hidden" style={{ height }}>
            <div
                ref={inner}
                className="pointer-events-none absolute top-0 left-0 origin-top-left bg-white"
                style={{ width: DESIGN_WIDTH, transform: `scale(${scale})` }}
                inert
            >
                {children}
            </div>
        </div>
    );
}
