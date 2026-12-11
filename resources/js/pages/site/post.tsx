import { Rich } from '@/components/cng/cms/blocks';
import SiteChrome from '@/components/cng/cms/site-chrome';
import { type SiteChromeProps } from '@/components/cng/cms/types';
import { __ } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { formatDate, PostCardView, type PostCard } from './blog';

interface Props extends SiteChromeProps {
    post: PostCard & { body: string };
    more: PostCard[];
}

/** One blog post (/blog/{slug}). */
export default function Post({ post, more, ...chrome }: Props) {
    return (
        <SiteChrome {...chrome}>
            <Head title={post.title} />
            <article>
                <header className="px-4 pt-12 pb-10 sm:px-6 sm:pt-16 lg:px-8">
                    <div className="mx-auto max-w-3xl">
                        <Link href="/blog" className="inline-flex items-center gap-1.5 text-sm font-medium text-[#231F20]/60 hover:text-[#231F20]">
                            <ArrowLeft className="size-4" aria-hidden="true" /> {__('All posts')}
                        </Link>
                        {post.category && <p className="mt-8 text-xs font-semibold tracking-[0.18em] text-[#990000] uppercase">{post.category}</p>}
                        <h1 className="mt-3 text-4xl leading-tight font-semibold tracking-tight text-balance sm:text-5xl">{post.title}</h1>
                        <p className="mt-5 text-[#231F20]/60">
                            {post.author} · {formatDate(post.date)} · {__(':n min read', { n: post.minutes })}
                        </p>
                    </div>
                </header>
                {post.cover && (
                    <div className="px-4 sm:px-6 lg:px-8">
                        <img src={post.cover} alt="" className="mx-auto aspect-[16/9] w-full max-w-5xl rounded-3xl object-cover" />
                    </div>
                )}
                <div className="px-4 py-12 sm:px-6 lg:px-8">
                    <Rich html={post.body} className="mx-auto max-w-3xl" />
                </div>
            </article>
            {more.length > 0 && (
                <section className="bg-[#F6F5F4] px-4 py-16 sm:px-6 lg:px-8">
                    <div className="mx-auto max-w-7xl">
                        <h2 className="text-2xl font-semibold tracking-tight">{__('More from the blog')}</h2>
                        <div className="mt-8 grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
                            {more.map((p) => (
                                <PostCardView key={p.slug} post={p} />
                            ))}
                        </div>
                    </div>
                </section>
            )}
        </SiteChrome>
    );
}
