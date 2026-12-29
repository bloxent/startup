import { Button, Input, toast } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { at, between, get, send, why, type Kept, type Known, type Whole } from './api';
import type { Draft } from './Page';
import { Ask, Between, Dot, Empty, Field, Pending, Quiet, Wrong } from './parts';
import { saved } from './step';
import { useWords } from './words';

/** Sets of pieces: well-known ones for Java, those of the administrators, and one's own. */
export default function Presets({ uuid, data, now, busy, tell }: { uuid: string; data: Whole; now: Draft | null; busy: boolean; tell: (raws: string[], image?: string) => Promise<boolean> }) {
    const { t, number } = useWords();
    const client = useQueryClient();
    const image = now?.image ?? data.image;
    const all = useQuery({ queryKey: ['startupx', uuid, 'presets', image, data.seen], enabled: data.family !== null, queryFn: () => get<{ known: Known[]; kept: Kept[]; keeps: number }>(`${at(uuid)}/presets`, { image }) });
    const [look, setLook] = useState<{ id: string; name: string } | null>(null);
    const [keep, setKeep] = useState(false);
    if (data.family === null) {
        return (
            <Empty title={t('closed')}>
                <Quiet>{t('closed_text')}</Quiet>
            </Empty>
        );
    }
    if (!all.data || !now) return <Pending error={all.error} again={() => void all.refetch()} />;
    const { known, kept } = all.data;
    const may = data.can.change && !data.stops;
    const forget = async (id: number) => {
        try {
            await send('delete', `${at(uuid)}/presets/${id}`);
            await client.invalidateQueries({ queryKey: ['startupx', uuid, 'presets'] });
        } catch (cause) {
            toast.error(why(cause));
        }
    };
    return (
        <>
            {known.length > 0 && (
                <section>
                    <h2>{t('sets.known')}</h2>
                    <Quiet>{data.memory > 0 ? t('sets.known_text', { limit: number(data.memory), heap: number(data.heap) }) : t('sets.known_free')}</Quiet>
                    <ul className='startupx-blocks'>
                        {known.map((one) => (
                            <li key={one.id} className='startupx-block-card'>
                                <div className='startupx-block-head'>
                                    <h3>{t(`set.${one.id}`)}</h3>
                                    <span className='startupx-buttons'>
                                        <button type='button' className='startupx-link' onClick={() => setLook({ id: one.id, name: t(`set.${one.id}`) })} aria-label={t('sets.look_at', { name: t(`set.${one.id}`) })}>
                                            {t('sets.look')}
                                        </button>
                                    </span>
                                </div>
                                <p className='startupx-quiet'>{t(`set.${one.id}_text`)}</p>
                                {one.why && (
                                    <p className='startupx-quiet'>
                                        <Dot tone='wait' /> {t(`set.why_${one.why}`, { java: one.facts.java, limit: number(one.facts.limit), from: number(one.facts.from) })}
                                    </p>
                                )}
                                {one.source && (
                                    <a className='startupx-link' href={one.source} target='_blank' rel='noreferrer'>
                                        {t('sets.source', { site: new URL(one.source).hostname })}
                                    </a>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            <section>
                <div className='startupx-line'>
                    <div>
                        <h2>{t('sets.kept')}</h2>
                        <Quiet>{t('sets.kept_text')}</Quiet>
                    </div>
                    {all.data.keeps > 0 && (
                        <Button isSecondary onClick={() => setKeep(true)}>
                            {t('sets.keep')}
                        </Button>
                    )}
                </div>
                {kept.length === 0 ? (
                    <Empty title={t('sets.none')}>{all.data.keeps === 0 && <Quiet>{t('sets.none_text')}</Quiet>}</Empty>
                ) : (
                    <ul className='startupx-list startupx-box'>
                        {kept.map((one) => (
                            <li key={one.id} className='startupx-row'>
                                <span>
                                    <bdi className='startupx-strong'>{one.name}</bdi>
                                    <Quiet>{one.about || (one.mine ? t('sets.mine') : t('sets.shared'))}</Quiet>
                                </span>
                                <span className='startupx-buttons'>
                                    <button type='button' className='startupx-link' onClick={() => setLook({ id: String(one.id), name: one.name })} aria-label={t('sets.look_at', { name: one.name })}>
                                        {t('sets.look')}
                                    </button>
                                    {one.mine && (
                                        <button type='button' className='startupx-link' onClick={() => void forget(one.id)} aria-label={t('var.delete_of', { name: one.name })}>
                                            {t('delete')}
                                        </button>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
            {look && <Look uuid={uuid} set={look} now={now} may={may} busy={busy} onClose={() => setLook(null)} onTake={(raws) => tell(raws)} />}
            {keep && <Keep uuid={uuid} raws={now.raws} onClose={() => setKeep(false)} onDone={() => client.invalidateQueries({ queryKey: ['startupx', uuid, 'presets'] })} />}
        </>
    );
}

/** What a set would change in this command, before it does. */
function Look({ uuid, set, now, may, busy, onClose, onTake }: { uuid: string; set: { id: string; name: string }; now: Draft; may: boolean; busy: boolean; onClose: () => void; onTake: (raws: string[]) => Promise<boolean> }) {
    const { t } = useWords();
    const { data, error, refetch } = useQuery({ queryKey: ['startupx', uuid, 'apply', set.id, now.raws, now.image], queryFn: () => send<{ pieces: string[] }>('post', `${at(uuid)}/presets/apply`, { set: set.id, pieces: now.raws, image: now.image }), retry: false });
    const changes = data ? between(now.raws, data.pieces) : null;
    const none = !!changes && changes.gone.length + changes.come.length === 0;
    return (
        <Ask
            title={set.name}
            wide
            kept
            busy={busy}
            onClose={onClose}
            footer={
                <>
                    <Button isSecondary disabled={busy} onClick={onClose}>
                        {t('close')}
                    </Button>
                    {may && (
                        <Button isLoading={busy} disabled={!data || none} onClick={() => void onTake(data!.pieces).then((good) => good && onClose())}>
                            {t('put_in')}
                        </Button>
                    )}
                </>
            }
        >
            {!changes ? (
                <Pending error={error} again={() => void refetch()} />
            ) : none ? (
                <p>{t('sets.has')}</p>
            ) : (
                <>
                    <Quiet>{t('sets.changes')}</Quiet>
                    <Between {...changes} />
                </>
            )}
        </Ask>
    );
}

function Keep({ uuid, raws, onClose, onDone }: { uuid: string; raws: string[]; onClose: () => void; onDone: () => Promise<void> }) {
    const { t } = useWords();
    const [name, setName] = useState('');
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState<string | null>(null);
    const save = async () => {
        setBusy(true);
        try {
            await send('post', `${at(uuid)}/presets`, { name: name.trim(), pieces: raws });
            saved();
            await onDone();
            onClose();
        } catch (cause) {
            setTrouble(why(cause));
            setBusy(false);
        }
    };
    return (
        <Ask
            title={t('sets.keep')}
            busy={busy}
            onClose={onClose}
            footer={
                <>
                    <Button isSecondary disabled={busy} onClick={onClose}>
                        {t('cancel')}
                    </Button>
                    <Button isLoading={busy} disabled={!name.trim()} onClick={() => void save()}>
                        {t('save')}
                    </Button>
                </>
            }
        >
            <form
                className='startupx-stack'
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!busy && name.trim()) void save();
                }}
            >
                <Field label={t('sets.name')}>{(id) => <Input id={id} autoFocus maxLength={60} value={name} onChange={(event) => setName(event.currentTarget.value)} />}</Field>
                <Quiet>{t('sets.keep_text')}</Quiet>
                <Wrong>{trouble}</Wrong>
            </form>
        </Ask>
    );
}
