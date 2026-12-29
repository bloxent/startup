import { Button, Input, Select, Switch } from '@pterodactyl/sdk';
import { useState } from 'react';
import { written, type Piece, type Shelved, type Whole } from './api';
import { Ask, Choices, Code, Field, Quiet, Says, Wrong } from './parts';
import { saved } from './step';
import { useWords } from './words';

type One = Pick<Piece, 'type' | 'start' | 'shape' | 'text'>;

/** The field for a value, by what the value is. */
export function ValueField({ one, value, onChange, data }: { one: One; value: string; onChange: (value: string) => void; data: Whole }) {
    const { t } = useWords();
    const [kind = '', least, most] = one.type.split(':');
    if (one.type.includes('|')) return <Choices label={t('value')} all={one.type.split('|').map((id) => ({ id, name: <Code>{id}</Code> }))} now={value} onChange={onChange} columns />;
    const help = kind === 'int' ? t('help.int', { least: least!, most: most! }) : kind === 'mem' ? t('help.mem') : kind === 'pct' ? t('help.pct') : kind === 'port' ? t('help.port') : kind === 'file' ? t('help.file', { ending: `.${least}` }) : t('help.word');
    // Only names whose value can be nothing but one plain word are offered; the panel refuses the others.
    const names = data.names.filter((name) => name.plain);
    const chosen = /^\{\{(\w+)\}\}$/.exec(value)?.[1] ?? '';
    return (
        <>
            {!chosen && (
                <Field label={t('value')} help={help}>
                    {(id) => <Input id={id} dir='ltr' autoComplete='off' spellCheck={false} autoFocus inputMode={['int', 'port'].includes(kind) ? 'numeric' : undefined} value={value} onChange={(event) => onChange(event.currentTarget.value)} />}
                </Field>
            )}
            {names.length > 0 && kind !== 'file' && (
                <Field label={t('from_name')} help={chosen ? t('from_name_now', { value: names.find((name) => name.name === chosen)?.value ?? '' }) : undefined}>
                    {(id) => <Select id={id} value={chosen} onChange={(next) => onChange(next ? `{{${next}}}` : '')} options={[{ value: '', label: t('from_none') }, ...names.map((name) => ({ value: name.name, label: name.label ? `${name.name} (${name.label})` : name.name }))]} />}
                </Field>
            )}
        </>
    );
}

export default function EditPiece({ piece, data, onClose, onSave }: { piece: Piece; data: Whole; onClose: () => void; onSave: (raw: string) => Promise<string | null> }) {
    const { t } = useWords();
    const [value, setValue] = useState(piece.value ?? '');
    const [on, setOn] = useState(piece.on);
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState<string | null>(null);
    // The quotes stay as they are in this command.
    const quote = /^\S+ (\\?")/.exec(piece.raw)?.[1] ?? null;
    const raw = written(piece, value.trim(), on, quote);
    const send = async () => {
        setBusy(true);
        const no = raw === piece.raw ? null : await onSave(raw);
        setBusy(false);
        setTrouble(no);
        if (!no) {
            saved();
            onClose();
        }
    };
    return (
        <Ask
            title={t('change_title')}
            busy={busy}
            onClose={onClose}
            footer={
                <>
                    <Button isSecondary disabled={busy} onClick={onClose}>
                        {t('cancel')}
                    </Button>
                    <Button isLoading={busy} disabled={piece.shape !== '+' && !value.trim()} onClick={() => void send()}>
                        {t('take_over')}
                    </Button>
                </>
            }
        >
            <form
                className='startupx-stack'
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!busy && (piece.shape === '+' || value.trim())) void send();
                }}
            >
                <Quiet><Says>{piece.text}</Says></Quiet>
                {piece.shape === '+' ? <Switch checked={on} onChange={(next: boolean) => setOn(next)} label={t('switched')} /> : <ValueField one={piece} value={value} onChange={setValue} data={data} />}
                <Code block>{raw}</Code>
                <Wrong>{trouble}</Wrong>
            </form>
        </Ask>
    );
}

/** A value to begin with, where there is one that is right for this server. */
export const begin = (one: Shelved, data: Whole): string => {
    const [kind, least] = one.type.split(':');
    if (one.type.includes('|')) return one.type.split('|')[0]!;
    if (one.id === 'java.xmx' || one.id === 'java.xms') return data.memory > 0 ? `${data.heap}M` : '';
    if (one.id === 'node.memory') return data.memory > 0 ? String(data.heap) : '';
    if (kind === 'pct') return '80.0';
    if (kind === 'port') return '{{SERVER_PORT}}';
    return kind === 'int' && least === '1' ? '1' : '';
};
