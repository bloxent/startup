import { Button, CopyOnClick, Select } from '@pterodactyl/sdk';
import { useRef, useState } from 'react';
import type { Found, Piece, Whole, Zone } from './api';
import { between } from './api';
import type { Draft } from './Page';
import { Ask, Between, Code, Dot, Field, Pending, Quiet, Says } from './parts';
import EditPiece from './EditPiece';
import EggValue from './EggValue';
import Fronts from './Fronts';
import Shelf from './Shelf';
import { useWords } from './words';

interface All {
    uuid: string;
    data: Whole;
    now: Draft | null;
    base: string[];
    error: unknown;
    again: () => void;
    busy: boolean;
    change: (raws: string[], image?: string) => Promise<string | null>;
    tell: (raws: string[], image?: string) => Promise<boolean>;
    onOriginal: () => void;
    onFront: () => Promise<unknown> | void;
}

export default function Blocks({ uuid, data, now, base, error, again, busy, change, tell, onOriginal, onFront }: All) {
    const { t } = useWords();
    const [edit, setEdit] = useState<number | null>(null);
    const [value, setValue] = useState<string | null>(null);
    const [add, setAdd] = useState(false);
    const [compare, setCompare] = useState(false);
    const list = useRef<HTMLDivElement>(null);

    if (data.family === null) {
        return (
            <>
                <section className='startupx-box'>
                    <h2>{t('closed')}</h2>
                    <Quiet>{t('closed_text')}</Quiet>
                    <Fronts server={data.id} all={data.fronts} out={data.fronts.some((one) => one.out) && !data.stops} onDone={onFront} />
                    <Code block>{data.line.text}</Code>
                    {!data.original.same && data.can.original && (
                        <Button isSecondary disabled={busy || !!data.stops} onClick={() => setCompare(true)}>
                            {t('compare')}
                        </Button>
                    )}
                </section>
                {compare && <Compare data={data} raws={null} busy={busy} onClose={() => setCompare(false)} onWhole={onOriginal} />}
            </>
        );
    }
    if (!now) return <Pending error={error} again={again} />;

    const { pieces, found } = now.seen;
    const may = data.can.change && !data.stops;
    const at = (place: number) => found.filter((one) => one.at.includes(place));
    const tone = (place: number) => (at(place).some((one) => one.level === 'bad') ? 'bad' : at(place).length ? 'wait' : undefined);
    const jump = (place: number) => {
        const block = list.current?.querySelector<HTMLElement>(`[data-at='${place}']`);
        block?.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        block?.focus({ preventScroll: true });
    };
    const zones = (['vm', 'main', 'args'] as Zone[]).map((zone) => ({ zone, all: pieces.map((piece, place) => ({ piece, place })).filter((one) => one.piece.zone === zone) })).filter((one) => one.all.length > 0);
    const loose = found.filter((one) => one.at.length === 0);
    const raws = pieces.map((one) => one.raw);
    const fresh = [...between(base, raws).come];
    const isNew = (raw: string) => {
        const here = fresh.indexOf(raw);
        if (here >= 0) fresh.splice(here, 1);
        return here >= 0;
    };
    const Repair = ({ one }: { one: Found }) => (
        <li>
            <span>
                <Dot tone={one.level === 'bad' ? 'bad' : 'wait'} /> <Says>{one.text}</Says>
            </span>
            {one.fix && may && (
                <button type='button' className='startupx-link' disabled={busy} onClick={() => void tell(one.fix!)}>
                    {t('repair')}
                </button>
            )}
        </li>
    );

    return (
        <>
            <section className='startupx-box'>
                <div className='startupx-line'>
                    <h2>{t('line')}</h2>
                    <div className='startupx-buttons'>
                        <CopyOnClick text={now.seen.text}>
                            <button type='button' className='startupx-link'>
                                {t('copy')}
                            </button>
                        </CopyOnClick>
                        <button type='button' className='startupx-link' onClick={() => setCompare(true)}>
                            {t('compare')}
                        </button>
                    </div>
                </div>
                <p dir='ltr' className='startupx-command'>
                    {data.line.before && <span className='startupx-around'>{data.line.before}</span>}
                    <span>{data.line.program}</span>
                    {pieces.map((piece, place) => (
                        <button key={place} type='button' data-tone={tone(place)} onClick={() => jump(place)} aria-label={t('jump', { piece: piece.shown })}>
                            {piece.shown}
                        </button>
                    ))}
                    {data.line.after && <span className='startupx-around'>{data.line.after}</span>}
                </p>
                {found.length === 0 ? (
                    <p>
                        <Dot tone='good' /> {t('fine')}
                    </p>
                ) : (
                    <p>
                        <Dot tone={found.some((one) => one.level === 'bad') ? 'bad' : 'wait'} /> {t(found.some((one) => one.level === 'bad') ? 'found_bad' : 'found', { count: found.length })}
                    </p>
                )}
                {loose.length > 0 && (
                    <ul className='startupx-found'>
                        {loose.map((one) => (
                            <Repair key={one.word} one={one} />
                        ))}
                    </ul>
                )}
                {!data.can.files && (data.family === 'java' || data.family === 'node' || data.family === 'python') && <Quiet>{t('no_files')}</Quiet>}
            </section>

            {data.images.length > 1 && (
                <section className='startupx-box'>
                    <Field label={t('image')} help={data.can.image ? t('image_text') : t('image_fixed')}>
                        {(id) => (
                            <Select
                                id={id}
                                value={now.image}
                                disabled={!data.can.image || busy || !!data.stops}
                                onChange={(next) => void tell(raws, String(next))}
                                options={[...(data.images.some((one) => one.image === now.image) ? [] : [{ value: now.image, label: now.image }]), ...data.images.map((one) => ({ value: one.image, label: one.label }))]}
                            />
                        )}
                    </Field>
                </section>
            )}

            <div ref={list} className='startupx-in'>
                <Fronts server={data.id} all={data.fronts} out={data.fronts.some((one) => one.out) && !data.stops} onDone={onFront} />
                {zones.map(({ zone, all }) => (
                    <section key={zone} aria-label={t(`zone.${zone}`)}>
                        <h2 className='startupx-zone'>{t(zone === 'vm' ? `zone.vm_${data.family}` : zone === 'args' && zones.length === 1 ? 'zone.all' : `zone.${zone}`)}</h2>
                        <ul className='startupx-blocks'>
                            {all.map(({ piece, place }) => (
                                <li key={`${place}-${piece.raw}`} data-at={place} tabIndex={-1} className='startupx-block-card' data-tone={tone(place)} data-new={isNew(piece.raw) || undefined}>
                                    <div className='startupx-block-head'>
                                        <Code>{piece.shown}</Code>
                                        {may && !piece.fixed && (
                                            <span className='startupx-buttons'>
                                                {piece.shape !== '' && piece.shape !== null && (piece.id !== 'java.property' || data.can.words) && (
                                                    <button type='button' className='startupx-link' disabled={busy} onClick={() => setEdit(place)} aria-label={t('change_piece', { piece: piece.shown })}>
                                                        {t('change')}
                                                    </button>
                                                )}
                                                {!piece.main && (
                                                    <button type='button' className='startupx-link' disabled={busy} onClick={() => void tell(raws.filter((_, other) => other !== place))} aria-label={t('take_piece', { piece: piece.shown })}>
                                                        {t('take')}
                                                    </button>
                                                )}
                                            </span>
                                        )}
                                    </div>
                                    <p className='startupx-quiet'><Says>{piece.text}</Says></p>
                                    {may && piece.fixed && <p className='startupx-quiet startupx-fixed'>{t(`fixed.${piece.fixed}`)}</p>}
                                    <Values piece={piece} data={data} onEdit={setValue} />
                                    {at(place).length > 0 && (
                                        <ul className='startupx-found'>
                                            {at(place).map((one) => (
                                                <Repair key={one.word} one={one} />
                                            ))}
                                        </ul>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>
            {may && (
                <Button isSecondary disabled={busy} onClick={() => setAdd(true)}>
                    {t('add')}
                </Button>
            )}
            {!data.can.change && data.can.opened && !data.stops && <Quiet>{t('only_look')}</Quiet>}

            {edit !== null && pieces[edit] && <EditPiece piece={pieces[edit]} data={data} onClose={() => setEdit(null)} onSave={(raw) => change(raws.map((one, place) => (place === edit ? raw : one)))} />}
            {add && <Shelf uuid={uuid} data={data} has={pieces} onClose={() => setAdd(false)} onAdd={(raw) => change([...raws, raw])} />}
            {value !== null && <EggValue uuid={uuid} name={data.names.find((one) => one.name === value)!} onClose={() => setValue(null)} onDone={() => void change(raws)} />}
            {compare && <Compare data={data} raws={raws} busy={busy} onClose={() => setCompare(false)} onWhole={onOriginal} onDraft={may ? (all) => void tell(all).then((good) => good && setCompare(false)) : undefined} />}
        </>
    );
}

/** The names in a piece with what they stand for. A value of the egg can be changed right there, by the panel's own way. */
function Values({ piece, data, onEdit }: { piece: Piece; data: Whole; onEdit: (name: string) => void }) {
    const { t } = useWords();
    const all = piece.names.map((name) => data.names.find((one) => one.name === name) ?? { name, kind: 'egg' as const, label: '', value: null, plain: false, editable: false });
    if (all.length === 0) return null;
    return (
        <ul className='startupx-values'>
            {all.map((one) => (
                <li key={one.name}>
                    <Code>{one.name}</Code>
                    <span className='startupx-quiet'>{one.label || t(`kind.${one.kind}`)}</span>
                    {one.editable && data.can.original && (
                        <button type='button' className='startupx-link' onClick={() => onEdit(one.name)} aria-label={t('change_piece', { piece: one.name })}>
                            {t('change')}
                        </button>
                    )}
                </li>
            ))}
        </ul>
    );
}

function Compare({ data, raws, busy, onClose, onWhole, onDraft }: { data: Whole; raws: string[] | null; busy: boolean; onClose: () => void; onWhole: () => void; onDraft?: (raws: string[]) => void }) {
    const { t } = useWords();
    const first = data.original.pieces.map((one) => one.raw);
    // Around the program something else stands, or it is another program: then only the whole command can be put back.
    const same = raws !== null && data.line.before === data.original.before && data.line.after === data.original.after && data.line.program === data.original.program;
    const { gone, come } = between(first, raws ?? []);
    const equal = same ? gone.length + come.length === 0 : data.original.same;
    return (
        <Ask
            title={t('compare_title')}
            wide
            onClose={onClose}
            footer={
                <>
                    <Button isSecondary onClick={onClose}>
                        {t('close')}
                    </Button>
                    {!equal && data.can.original && !data.stops && (same ? onDraft && <Button isLoading={busy} onClick={() => onDraft(first)}>{t('to_original')}</Button> : data.can.save && <Button isLoading={busy} onClick={onWhole}>{t('to_original_now')}</Button>)}
                </>
            }
        >
            {equal ? <p>{t('compare_same')}</p> : same ? <Between gone={gone} come={come} /> : null}
            {!same && !equal && (
                <>
                    <Quiet>{t('compare_now')}</Quiet>
                    <Code block>{data.line.text}</Code>
                </>
            )}
            <Quiet>{t('compare_egg')}</Quiet>
            <Code block>{data.original.text}</Code>
        </Ask>
    );
}
