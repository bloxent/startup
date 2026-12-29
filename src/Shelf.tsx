import { Button, Input } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { at, get, written, type Piece, type Shelved, type Whole } from './api';
import { begin, ValueField } from './EditPiece';
import { Ask, Code, Field, Heard, Pending, Quiet, Says, Wrong } from './parts';
import { saved } from './step';
import { useWords } from './words';

/** Every piece that can be put in, in words, with a search over names and words. */
export default function Shelf({ uuid, data, has, onClose, onAdd }: { uuid: string; data: Whole; has: Piece[]; onClose: () => void; onAdd: (raw: string) => Promise<string | null> }) {
    const { t } = useWords();
    const shelf = useQuery({ queryKey: ['startupx', uuid, 'shelf', data.seen], queryFn: () => get<{ pieces: Shelved[] }>(`${at(uuid)}/shelf`) });
    const [search, setSearch] = useState('');
    const [one, setOne] = useState<Shelved | null>(null);
    const [value, setValue] = useState('');
    const [own, setOwn] = useState(false);
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState<string | null>(null);
    const there = new Set(has.map((piece) => piece.id));
    const found = useMemo(() => {
        const words = search.toLowerCase().split(/\s+/).filter(Boolean);
        return (shelf.data?.pieces ?? []).filter((piece) => words.every((word) => `${piece.start} ${piece.text}`.toLowerCase().includes(word)));
    }, [shelf.data, search]);
    const choose = (piece: Shelved) => {
        setOne(piece);
        setValue(begin(piece, data));
        setTrouble(null);
    };
    const raw = own ? value.trim().replace(/\s+/g, ' ') : one ? written(one, value.trim(), true, one.quote) : '';
    const send = async (what = raw) => {
        setBusy(true);
        const no = await onAdd(what);
        setBusy(false);
        setTrouble(no);
        if (!no) {
            saved();
            onClose();
        }
    };
    const back = () => {
        setOne(null);
        setOwn(false);
        setValue('');
        setTrouble(null);
    };
    const needs = own || (one !== null && one.type !== '');
    return (
        <Ask
            title={t('add_title')}
            wide
            kept={!needs}
            busy={busy}
            onClose={onClose}
            footer={
                <>
                    <Button isSecondary disabled={busy} onClick={one || own ? back : onClose}>
                        {t(one || own ? 'back' : 'cancel')}
                    </Button>
                    {(one || own) && (
                        <Button isLoading={busy} disabled={needs && !value.trim()} onClick={() => void send()}>
                            {t('put_in')}
                        </Button>
                    )}
                </>
            }
        >
            {one || own ? (
                <form
                    className='startupx-stack'
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (!busy && (!needs || value.trim())) void send();
                    }}
                >
                    {one && <Quiet><Says>{one.text}</Says></Quiet>}
                    {one && needs && <ValueField one={one} value={value} onChange={setValue} data={data} />}
                    {own && (
                        <Field label={t('own_piece')} help={t('own_piece_text')}>
                            {(id) => <Input id={id} dir='ltr' autoFocus autoComplete='off' spellCheck={false} value={value} onChange={(event) => setValue(event.currentTarget.value)} />}
                        </Field>
                    )}
                    {raw && <Code block>{raw}</Code>}
                    <Wrong>{trouble}</Wrong>
                </form>
            ) : !shelf.data ? (
                <Pending error={shelf.error} again={() => void shelf.refetch()} />
            ) : (
                <>
                    <Heard label={t('search')}>{(id) => <Input id={id} type='search' placeholder={t('search')} value={search} onChange={(event) => setSearch(event.currentTarget.value)} />}</Heard>
                    {found.length === 0 ? (
                        <Quiet>{t(shelf.data.pieces.length === 0 ? 'shelf_empty' : 'nothing_found')}</Quiet>
                    ) : (
                        <ul className='startupx-shelf'>
                            {found.map((piece) => (
                                <li key={piece.id}>
                                    <button type='button' className='startupx-choice' onClick={() => choose(piece)}>
                                        <Code>{written(piece, piece.type ? '…' : '')}</Code>
                                        <span className='startupx-quiet'>
                                            <Says>{piece.text}</Says>
                                            {there.has(piece.id) && ` ${t('there')}`}
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                    {data.can.words && (
                        <button type='button' className='startupx-link' onClick={() => setOwn(true)}>
                            {t('own_piece_open')}
                        </button>
                    )}
                </>
            )}
        </Ask>
    );
}
