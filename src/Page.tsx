import { Button, PageContentBlock, PageHeading, Spinner, toast, useCurrentServerUuid, useNavigationBlocker, usePanelLocation, usePanelNavigate } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useCallback, useEffect, useRef, useState } from 'react';
import { at, between, send, wholeQuery, why, wordOf, type Checked, type Whole } from './api';
import Blocks from './Blocks';
import Decide from './Decide';
import { Pending, Quiet, Tabs } from './parts';
import Presets from './Presets';
import Record from './Record';
import { freely, letGo } from './step';
import TrialCard from './Trial';
import Variables from './Variables';
import { useWords } from './words';

const tabs = ['blocks', 'sets', 'variables', 'record'] as const;
type Tab = (typeof tabs)[number];

/** What stands on the page and is not saved. Each step can be taken back. */
export interface Draft {
    raws: string[];
    image: string;
    seen: Checked;
}

export default function Page() {
    const uuid = useCurrentServerUuid();
    const { t, silent, dir } = useWords();
    const { data, error, refetch } = useQuery({ ...wholeQuery(uuid ?? ''), enabled: !!uuid });
    if (silent || !uuid) {
        return (
            <PageContentBlock title='Startup'>
                <Spinner size='large' centered />
            </PageContentBlock>
        );
    }
    return (
        <PageContentBlock title={t('title')}>
            <div dir={dir} className='startupx-page'>
                <PageHeading title={t('title')} description={t('about')} />
                {data ? <Inside uuid={uuid} data={data} /> : <Pending error={error} again={() => void refetch()} />}
            </div>
        </PageContentBlock>
    );
}

function Inside({ uuid, data }: { uuid: string; data: Whole }) {
    const { t } = useWords();
    const client = useQueryClient();
    const search = usePanelLocation().search as Record<string, unknown> | undefined;
    const go = usePanelNavigate();
    const tab = tabs.find((one) => one === search?.tab) ?? 'blocks';
    const [steps, setSteps] = useState<Draft[]>([]);
    const [busy, setBusy] = useState(false);
    const [deciding, setDeciding] = useState(false);
    const base = data.line.pieces.map((one) => one.raw);
    // How it is now, looked at. A viewer sees the same as whoever may change it.
    const first = useQuery({
        queryKey: ['startupx', uuid, 'check', data.seen],
        enabled: data.family !== null,
        queryFn: () => send<Checked>('post', `${at(uuid)}/check`, { pieces: base }),
    });
    const now: Draft | null = steps.at(-1) ?? (first.data ? { raws: base, image: data.image, seen: first.data } : null);
    const changes = now ? between(base, now.raws) : { gone: [], come: [] };
    const moved = !!now && steps.length > 0 && now.raws.join('\n') !== base.join('\n');
    const dirty = moved || (!!now && now.image !== data.image);
    useNavigationBlocker(() => dirty && !freely(), { message: t('leave') });

    // Somebody else changed the command meanwhile: what was made here is looked at again, on top of theirs.
    const seen = useRef(data.seen);
    const last = steps.at(-1);
    const change = useCallback(
        async (raws: string[], image?: string): Promise<string | null> => {
            setBusy(true);
            try {
                const to = image ?? now?.image ?? data.image;
                const found = await send<Checked>('post', `${at(uuid)}/check`, { pieces: raws, image: to });
                setSteps((all) => [...all.slice(-49), { raws: found.pieces.map((one) => one.raw), image: to, seen: found }]);
                return null;
            } catch (cause) {
                return why(cause);
            } finally {
                setBusy(false);
            }
        },
        [uuid, now?.image, data.image]
    );
    useEffect(() => {
        if (seen.current === data.seen) return;
        seen.current = data.seen;
        if (last) void change(last.raws, last.image).then((no) => no && setSteps([]));
    }, [data.seen, last, change]);

    const tell = async (raws: string[], image?: string) => {
        const no = await change(raws, image);
        if (no) toast.error(no);
        return !no;
    };
    const reload = () => client.invalidateQueries({ queryKey: ['startupx', uuid] });
    const done = async () => {
        letGo();
        setSteps([]);
        setDeciding(false);
        await reload();
    };
    const open = (next: Tab) => {
        if (next !== tab) {
            // The draft lives on this page, whichever part of it is open.
            letGo();
            void go({ extension: 'startup', screen: 'main', params: { id: location.pathname.split('/')[2] ?? '' }, ...(next === 'blocks' ? {} : { search: { tab: next } }) } as never);
        }
    };
    const act = async (path: string, body?: unknown) => {
        setBusy(true);
        try {
            await send('post', `${at(uuid)}${path}`, body);
            await done();
        } catch (cause) {
            toast.error(why(cause));
            if (wordOf(cause) === 'changed') void reload();
        }
        setBusy(false);
    };

    return (
        <>
            <TrialCard aside={tab !== 'blocks'} uuid={uuid} trial={data.trial} mayStop={data.can.stop} onOver={reload} onAgain={data.can.change ? (raws) => void tell(raws) : undefined} />
            {data.stops && data.stops.word !== 'trial_on' && <p className='startupx-box'>{data.stops.text}</p>}
            {data.original.moved && (
                <div className='startupx-box startupx-line'>
                    <div>
                        <p>{t('moved')}</p>
                        <Quiet>{t('moved_text')}</Quiet>
                    </div>
                    {data.can.original && (
                        <div className='startupx-buttons'>
                            <Button isSecondary disabled={busy} onClick={() => void act('/stay')}>
                                {t('moved_stay')}
                            </Button>
                        </div>
                    )}
                </div>
            )}
            {!data.can.opened && !data.stops && <p className='startupx-box'>{t('not_opened')}</p>}
            <Tabs label={t('title')} now={tab} onChange={open} all={tabs.map((id) => ({ id, name: t(`tab.${id}`) }))} />
            <div key={tab} role='tabpanel' id='startupx-panel' aria-labelledby={`startupx-tab-${tab}`} className='startupx-in'>
                {tab === 'blocks' && <Blocks uuid={uuid} data={data} now={now} base={base} error={first.error} again={() => void first.refetch()} busy={busy} change={change} tell={tell} onFront={reload} onOriginal={() => void act('/original', { seen: data.seen })} />}
                {tab === 'sets' && <Presets uuid={uuid} data={data} now={now} busy={busy} tell={tell} />}
                {tab === 'variables' && <Variables uuid={uuid} data={data} />}
                {tab === 'record' && <Record uuid={uuid} data={data} tell={tell} onOpen={() => open('blocks')} />}
            </div>
            {dirty && (
                <div className='startupx-box startupx-line startupx-save' role='status'>
                    <p>{t('changed', { count: Math.max(1, changes.come.length, changes.gone.length) })}</p>
                    <div className='startupx-buttons'>
                        <Button.Text disabled={busy} onClick={() => setSteps([])}>
                            {t('discard')}
                        </Button.Text>
                        <Button isSecondary disabled={busy} onClick={() => setSteps((all) => all.slice(0, -1))}>
                            {t('undo')}
                        </Button>
                        <Button disabled={busy || !!data.stops} onClick={() => setDeciding(true)}>
                            {t('go_on')}
                        </Button>
                    </div>
                </div>
            )}
            {deciding && now && <Decide uuid={uuid} data={data} now={now} changes={changes} onClose={() => setDeciding(false)} onDone={done} onChanged={reload} />}
        </>
    );
}
