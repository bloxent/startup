import { Button, Input, PanelLink, Switch } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { at, get, send, why, type Name, type Own, type Whole } from './api';
import EggValue from './EggValue';
import { Ask, Code, Empty, Field, Pending, Quiet, Wrong } from './parts';
import { saved } from './step';
import { useWords } from './words';

/** What a server knows by name: variables of its owner, and beside them those of the egg. */
export default function Variables({ uuid, data }: { uuid: string; data: Whole }) {
    const { t } = useWords();
    const client = useQueryClient();
    const own = useQuery({ queryKey: ['startupx', uuid, 'variables'], queryFn: () => get<{ variables: Own[] }>(`${at(uuid)}/variables`) });
    const [edit, setEdit] = useState<Own | 'new' | null>(null);
    const [drop, setDrop] = useState<Own | null>(null);
    const [egg, setEgg] = useState<Name | null>(null);
    const done = () => client.invalidateQueries({ queryKey: ['startupx', uuid] });
    if (!own.data) return <Pending error={own.error} again={() => void own.refetch()} />;
    const all = own.data.variables;
    const may = data.can.own && !data.stops;
    const others = data.names.filter((one) => one.kind === 'egg');
    return (
        <>
            <section>
                <div className='startupx-line'>
                    <div>
                        <h2>{t('var.own')}</h2>
                        <Quiet>{t('var.own_text')}</Quiet>
                    </div>
                    {may && all.length < data.variables.most && all.length > 0 && <Button onClick={() => setEdit('new')}>{t('var.new')}</Button>}
                </div>
                {all.length === 0 ? (
                    <Empty title={t('var.none')}>
                        <Quiet>{t(data.can.own ? 'var.none_text' : 'var.closed')}</Quiet>
                        {may && data.variables.most > 0 && <Button onClick={() => setEdit('new')}>{t('var.new')}</Button>}
                    </Empty>
                ) : (
                    <ul className='startupx-list startupx-box startupx-variables'>
                        {all.map((one) => (
                            <li key={one.name} className='startupx-row'>
                                <span>
                                    <Code>{one.name}</Code>
                                    {one.why && <Quiet>{t(`var.why_${one.why}`)}</Quiet>}
                                </span>
                                <span className='startupx-quiet'>
                                    {one.secret ? t('var.secret') : one.value === '' ? t('var.empty') : <Code>{one.value}</Code>} {one.used && t('var.used')}
                                </span>
                                {may && (
                                    <span className='startupx-buttons'>
                                        <button type='button' className='startupx-link' onClick={() => setEdit(one)} aria-label={t('change_piece', { piece: one.name })}>
                                            {t('change')}
                                        </button>
                                        <button type='button' className='startupx-link' onClick={() => setDrop(one)} aria-label={t('var.delete_of', { name: one.name })}>
                                            {t('delete')}
                                        </button>
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                {data.can.own && all.length >= data.variables.most && all.length > 0 && <Quiet>{t('var.full', { count: data.variables.most })}</Quiet>}
            </section>
            {others.length > 0 && (
                <section>
                    <div className='startupx-line'>
                        <div>
                            <h2>{t('var.egg')}</h2>
                            <Quiet>{t('var.egg_text')}</Quiet>
                        </div>
                        <PanelLink className='startupx-link' destination={{ to: '/server/$id/startup', params: { id: location.pathname.split('/')[2] ?? '' } } as never}>
                            {t('var.panel')}
                        </PanelLink>
                    </div>
                    <ul className='startupx-list startupx-box startupx-variables'>
                        {others.map((one) => (
                            <li key={one.name} className='startupx-row'>
                                <span>
                                    <span className='startupx-block'>{one.label}</span>
                                    <Code>{one.name}</Code>
                                </span>
                                <span className='startupx-quiet'>{one.value ? <Code>{one.value}</Code> : t('var.empty')}</span>
                                {one.editable && data.can.original && (
                                    <button type='button' className='startupx-link' onClick={() => setEgg(one)} aria-label={t('change_piece', { piece: one.name })}>
                                        {t('change')}
                                    </button>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            {edit && <EditOwn uuid={uuid} one={edit === 'new' ? null : edit} onClose={() => setEdit(null)} onDone={done} />}
            {drop && <Drop uuid={uuid} one={drop} onClose={() => setDrop(null)} onDone={done} />}
            {egg && <EggValue uuid={uuid} name={egg} onClose={() => setEgg(null)} onDone={() => {}} />}
        </>
    );
}

function EditOwn({ uuid, one, onClose, onDone }: { uuid: string; one: Own | null; onClose: () => void; onDone: () => Promise<void> }) {
    const { t } = useWords();
    const [name, setName] = useState(one?.name ?? '');
    const [value, setValue] = useState(one?.value ?? '');
    const [secret, setSecret] = useState(one?.secret ?? false);
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState<string | null>(null);
    const save = async () => {
        setBusy(true);
        try {
            await send('put', `${at(uuid)}/variables`, { name: name.trim(), value, secret, new: !one });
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
            title={one ? one.name : t('var.new')}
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
                {!one && (
                    <Field label={t('var.name')} help={t('var.name_help')}>
                        {(id) => <Input id={id} dir='ltr' autoFocus autoComplete='off' spellCheck={false} maxLength={60} value={name} onChange={(event) => setName(event.currentTarget.value.toUpperCase().replace(/[^A-Z0-9_]/g, '_'))} />}
                    </Field>
                )}
                <Field label={t('value')} help={one?.secret ? t('var.secret_again') : t('var.value_help')}>
                    {(id) => <Input id={id} dir='ltr' autoFocus={!!one} autoComplete='off' spellCheck={false} maxLength={2000} type={secret ? 'password' : 'text'} value={value} onChange={(event) => setValue(event.currentTarget.value)} />}
                </Field>
                <Switch checked={secret} onChange={(next: boolean) => setSecret(next)} label={t('var.secret_label')} description={t('var.secret_text')} />
                <Wrong>{trouble}</Wrong>
            </form>
        </Ask>
    );
}

function Drop({ uuid, one, onClose, onDone }: { uuid: string; one: Own; onClose: () => void; onDone: () => Promise<void> }) {
    const { t } = useWords();
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState<string | null>(null);
    const go = async () => {
        setBusy(true);
        try {
            await send('delete', `${at(uuid)}/variables/${one.name}`);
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
            title={t('var.delete_title')}
            busy={busy}
            onClose={onClose}
            footer={
                <>
                    <Button isSecondary disabled={busy} onClick={onClose}>
                        {t('cancel')}
                    </Button>
                    <Button.Danger isLoading={busy} onClick={() => void go()}>
                        {t('delete')}
                    </Button.Danger>
                </>
            }
        >
            <p>{t('var.delete_text', { name: one.name })}</p>
            <Wrong>{trouble}</Wrong>
        </Ask>
    );
}
