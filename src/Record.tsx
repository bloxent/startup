import { Button, toast } from '@pterodactyl/sdk';
import { useInfiniteQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { at, between, get, send, why, type Entry, type Whole } from './api';
import { Between, Code, Dot, Empty, Pending, Quiet } from './parts';
import { useWords } from './words';

const words = (command: string) => command.split(/\s+/).filter(Boolean);

/** Every command there was, newest first. What an entry changed is seen against the one before it. */
export default function Record({ uuid, data, tell, onOpen }: { uuid: string; data: Whole; tell: (raws: string[], image?: string) => Promise<boolean>; onOpen: () => void }) {
    const { t, moment } = useWords();
    const { data: read, error, refetch, hasNextPage, fetchNextPage, isFetchingNextPage } = useInfiniteQuery({
        queryKey: ['startupx', uuid, 'history'],
        initialPageParam: undefined as number | undefined,
        queryFn: ({ pageParam }) => get<{ rows: Entry[]; more: number | null }>(`${at(uuid)}/history`, { before: pageParam }),
        getNextPageParam: (last) => last.more ?? undefined,
    });
    const [busy, setBusy] = useState<number | null>(null);
    if (!read) return <Pending error={error} again={() => void refetch()} />;
    const rows = read.pages.flatMap((page) => page.rows);
    if (rows.length === 0) {
        return (
            <Empty title={t('record.none')}>
                <Quiet>{t('record.none_text')}</Quiet>
            </Empty>
        );
    }
    const back = async (one: Entry) => {
        setBusy(one.id);
        try {
            const from = await send<{ pieces: string[]; image: string | null }>('post', `${at(uuid)}/from`, { entry: one.id });
            if (await tell(from.pieces, from.image ?? undefined)) onOpen();
        } catch (cause) {
            toast.error(why(cause));
        }
        setBusy(null);
    };
    return (
        <>
            <ol className='startupx-blocks'>
                {rows.map((one, place) => {
                    const before = one.command ? rows.slice(place + 1).find((other) => other.command) : undefined;
                    const changes = one.command && before?.command ? between(words(before.command), words(one.command)) : null;
                    return (
                        <li key={one.id} className='startupx-block-card'>
                            <div className='startupx-block-head'>
                                <div>
                                    <p className='startupx-strong'>
                                        {t(`record.${one.what}`, { name: one.facts.name ?? '' })}
                                        {one.now && one.command && (
                                            <span className='startupx-now'>
                                                <Dot tone='good' /> {t('record.now')}
                                            </span>
                                        )}
                                    </p>
                                    <Quiet>
                                        <time dateTime={new Date(one.at * 1000).toISOString()}>{moment(one.at)}</time>
                                        {one.user && <bdi className='startupx-by'>{one.user}</bdi>}
                                    </Quiet>
                                </div>
                                {one.command && !one.now && !one.other && data.can.change && !data.stops && (
                                    <Button isSecondary isLoading={busy === one.id} disabled={busy !== null} onClick={() => void back(one)}>
                                        {t('record.back_to')}
                                    </Button>
                                )}
                            </div>
                            {one.other && <Quiet>{t('record.other_egg')}</Quiet>}
                            {changes && changes.gone.length + changes.come.length > 0 && <Between {...changes} />}
                            {one.command && (
                                <details className='startupx-fold'>
                                    <summary>{t('record.whole')}</summary>
                                    <Code block>{one.command}</Code>
                                    {one.image && <Code>{one.image}</Code>}
                                </details>
                            )}
                        </li>
                    );
                })}
            </ol>
            {hasNextPage && (
                <Button isSecondary isLoading={isFetchingNextPage} onClick={() => void fetchNextPage()}>
                    {t('more')}
                </Button>
            )}
        </>
    );
}
