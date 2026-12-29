import { Button, Input, NumberInput, PageContentBlock, PageHeading, PanelLink, Select, Spinner, Switch, TextArea, toast, useNavigationBlocker, usePanelLocation, usePanelNavigate } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { ADMIN, between, get, send, why, type Admin as Whole, type EggRules, type Other, type Rules, type Shared } from './api';
import { Ask, Between, Choices, Code, Dot, Empty, Field, Heard, Pending, Quiet, Save, Says, Tabs, Wrong } from './parts';
import Fronts from './Fronts';
import { freely, saved } from './step';
import { useWords } from './words';

const tabs = ['servers', 'rules', 'sets', 'settings'] as const;
type Tab = (typeof tabs)[number];

export default function Admin() {
    const { t, dir, silent } = useWords();
    const search = usePanelLocation().search as Record<string, unknown> | undefined;
    const go = usePanelNavigate();
    const tab = tabs.find((one) => one === search?.tab) ?? 'servers';
    const egg = Number(search?.egg ?? 0) || 0;
    const [dirty, setDirty] = useState(false);
    const { data, error, refetch } = useQuery({ queryKey: ['startupx', 'admin'], queryFn: () => get<Whole>(ADMIN) });
    useNavigationBlocker(() => dirty && !freely(), { message: t('leave') });
    useEffect(() => setDirty(false), [tab, egg]);
    const open = (next: Tab, of = 0) => void go({ extension: 'startup', screen: 'admin', search: { ...(next === 'servers' ? {} : { tab: next }), ...(of ? { egg: of } : {}) } });
    if (silent) {
        return (
            <PageContentBlock title='Startup'>
                <Spinner size='large' centered />
            </PageContentBlock>
        );
    }
    return (
        <PageContentBlock title={t('title')}>
            <div dir={dir} className='startupx-page'>
                <PageHeading title={t('title')} description={t('admin.about')} />
                <Tabs label={t('title')} now={tab} onChange={(next) => next !== tab && open(next)} all={tabs.map((id) => ({ id, name: t(`admin.${id}`), count: id === 'servers' ? data?.other : undefined }))} />
                <div key={tab} role='tabpanel' id='startupx-panel' aria-labelledby={`startupx-tab-${tab}`} className='startupx-in'>
                    {!data ? (
                        <Pending error={error} again={() => void refetch()} />
                    ) : tab === 'servers' ? (
                        <>
                            {!data.open && (
                                <div className='startupx-box startupx-line'>
                                    <p>{t('admin.shut')}</p>
                                    <Button isSecondary onClick={() => open('rules')}>
                                        {t('admin.rules')}
                                    </Button>
                                </div>
                            )}
                            <Servers data={data} />
                        </>
                    ) : tab === 'rules' ? (
                        <RulesOf key={egg} data={data} egg={egg} onEgg={(next) => open('rules', next)} onDirty={setDirty} />
                    ) : tab === 'sets' ? (
                        <Sets data={data} />
                    ) : (
                        <Settings data={data} onDirty={setDirty} />
                    )}
                </div>
            </div>
        </PageContentBlock>
    );
}

/** Who runs something else than the egg says, with what is different. */
function Servers({ data }: { data: Whole }) {
    const { t, moment } = useWords();
    const client = useQueryClient();
    const [typed, setTyped] = useState('');
    const [search, setSearch] = useState('');
    const [egg, setEgg] = useState(0);
    const [page, setPage] = useState(1);
    const [back, setBack] = useState<Other | null>(null);
    useEffect(() => {
        const wait = setTimeout(() => {
            setSearch(typed.trim());
            setPage(1);
        }, 300);
        return () => clearTimeout(wait);
    }, [typed]);
    const all = useQuery({ queryKey: ['startupx', 'admin', 'servers', search, egg, page], queryFn: () => get<{ count: number; rows: Other[] }>(`${ADMIN}/servers`, { search, egg, page }), placeholderData: (before) => before });
    if (data.other === 0) {
        return (
            <Empty title={t('admin.none')}>
                <Quiet>{t('admin.none_text')}</Quiet>
            </Empty>
        );
    }
    const pages = Math.max(1, Math.ceil((all.data?.count ?? 0) / 25));
    return (
        <>
            {data.trials > 0 && (
                <p className='startupx-box'>
                    <Dot tone='wait' /> {t('admin.trials', { count: data.trials })}
                </p>
            )}
            <div className='startupx-tools'>
                <Heard label={t('admin.search')}>{(id) => <Input id={id} type='search' placeholder={t('admin.search')} value={typed} onChange={(event) => setTyped(event.currentTarget.value)} />}</Heard>
                <Heard label={t('admin.egg')}>
                    {(id) => (
                        <Select
                            id={id}
                            value={String(egg)}
                            onChange={(next) => {
                                setEgg(Number(next));
                                setPage(1);
                            }}
                            options={[{ value: '0', label: t('admin.eggs_all') }, ...data.eggs.filter((one) => one.other > 0).map((one) => ({ value: String(one.id), label: `${one.name} (${one.other})` }))]}
                        />
                    )}
                </Heard>
            </div>
            {!all.data ? (
                <Pending error={all.error} again={() => void all.refetch()} />
            ) : all.data.rows.length === 0 ? (
                <Quiet>{t('nothing_found')}</Quiet>
            ) : (
                <ul className='startupx-blocks'>
                    {all.data.rows.map((one) => (
                        <li key={one.id} className='startupx-block-card'>
                            <div className='startupx-block-head'>
                                <div>
                                    <PanelLink className='startupx-link startupx-strong' destination={{ extension: 'startup', screen: 'main', params: { id: one.short } }}>
                                        <bdi>{one.name}</bdi>
                                    </PanelLink>
                                    <Quiet>
                                        <bdi>{one.owner}</bdi> <bdi className='startupx-by'>{one.egg}</bdi>
                                    </Quiet>
                                </div>
                                {one.command !== one.original && (
                                    <Button isSecondary onClick={() => setBack(one)}>
                                        {t('admin.back')}
                                    </Button>
                                )}
                            </div>
                            {one.command !== one.original && <Between {...between(one.original.split(/\s+/), one.command.split(/\s+/))} />}
                            <Fronts server={one.id} all={one.left} out onDone={() => client.invalidateQueries({ queryKey: ['startupx', 'admin'] })} />
                            <Quiet>{one.here ? (one.by && one.at ? t('admin.by', { user: one.by, day: moment(one.at) }) : t('admin.here')) : t('admin.elsewhere')}</Quiet>
                        </li>
                    ))}
                </ul>
            )}
            {pages > 1 && (
                <div className='startupx-buttons'>
                    <Button isSecondary disabled={page <= 1} onClick={() => setPage(page - 1)}>
                        {t('page_before')}
                    </Button>
                    <span className='startupx-quiet'>{t('page_of', { page, pages })}</span>
                    <Button isSecondary disabled={page >= pages} onClick={() => setPage(page + 1)}>
                        {t('page_next')}
                    </Button>
                </div>
            )}
            {back && <Back one={back} onClose={() => setBack(null)} onDone={() => client.invalidateQueries({ queryKey: ['startupx', 'admin'] })} />}
        </>
    );
}

function Back({ one, onClose, onDone }: { one: Other; onClose: () => void; onDone: () => Promise<void> }) {
    const { t } = useWords();
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState<string | null>(null);
    const go = async () => {
        setBusy(true);
        try {
            await send('post', `${ADMIN}/servers/${one.id}/original`, { command: one.command });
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
            title={t('admin.back')}
            wide
            busy={busy}
            onClose={onClose}
            footer={
                <>
                    <Button isSecondary disabled={busy} onClick={onClose}>
                        {t('cancel')}
                    </Button>
                    <Button isLoading={busy} onClick={() => void go()}>
                        {t('admin.back_yes')}
                    </Button>
                </>
            }
        >
            <p>{t('admin.back_text', { name: one.name })}</p>
            <Code block>{one.original}</Code>
            <Wrong>{trouble}</Wrong>
        </Ask>
    );
}

/** What people may change: for all eggs, or for one that has rules of its own. */
function RulesOf({ data, egg, onEgg, onDirty }: { data: Whole; egg: number; onEgg: (egg: number) => void; onDirty: (dirty: boolean) => void }) {
    const { t } = useWords();
    const client = useQueryClient();
    const { data: read, error, refetch } = useQuery({ queryKey: ['startupx', 'admin', 'egg', egg], queryFn: () => get<EggRules>(`${ADMIN}/eggs/${egg}`) });
    const [draft, setDraft] = useState<Rules | null>(null);
    const [search, setSearch] = useState('');
    const [busy, setBusy] = useState(false);
    const change = (next: Partial<Rules>) => {
        setDraft((now) => ({ ...(now ?? read!.rules), ...next }));
        onDirty(true);
    };
    const act = async (method: 'put' | 'delete', body?: unknown) => {
        setBusy(true);
        try {
            await send(method, `${ADMIN}/eggs/${egg}`, body);
            await client.invalidateQueries({ queryKey: ['startupx', 'admin'] });
            setDraft(null);
            onDirty(false);
        } catch (cause) {
            toast.error(why(cause));
        }
        setBusy(false);
    };
    const chooser = (
        <Field label={t('admin.for')}>
            {(id) => <Select id={id} value={String(egg)} disabled={draft !== null} onChange={(next) => onEgg(Number(next))} options={[{ value: '0', label: t('admin.eggs_all') }, ...data.eggs.map((one) => ({ value: String(one.id), label: one.own ? t('admin.egg_own', { name: one.name }) : one.name }))]} />}
        </Field>
    );
    if (!read) {
        return (
            <>
                {chooser}
                <Pending error={error} again={() => void refetch()} />
            </>
        );
    }
    const now = draft ?? read.rules;
    const held = egg !== 0 && !read.own && draft === null;
    const wanted = search.trim().toLowerCase();
    return (
        <>
            {chooser}
            {read.startup && <Code block>{read.startup}</Code>}
            {egg !== 0 && read.family === null && <Quiet>{t('admin.closed')}</Quiet>}
            {held ? (
                <div className='startupx-box startupx-line'>
                    <p>{t('admin.general')}</p>
                    <Button isSecondary onClick={() => change({})}>
                        {t('admin.own')}
                    </Button>
                </div>
            ) : (
                <>
                    {egg !== 0 && read.own && (
                        <button type='button' className='startupx-link' disabled={busy} onClick={() => void act('delete')}>
                            {t('admin.general_again')}
                        </button>
                    )}
                    <section className='startupx-box startupx-stack'>
                        {(['open', 'trial', 'images', 'own', 'words'] as const).map((key) => (
                            <Switch key={key} checked={now[key]} disabled={key !== 'open' && !now.open} onChange={(next: boolean) => change({ [key]: next })} label={t(`rule.${key}`)} description={t(`rule.${key}_text`)} />
                        ))}
                    </section>
                    {now.open && (
                        <>
                            <Choices
                                label={t('rule.rest')}
                                now={now.rest}
                                onChange={(rest) => change({ rest })}
                                columns
                                all={[
                                    { id: 'open', name: t('rule.rest_open') },
                                    { id: 'fixed', name: t('rule.rest_fixed') },
                                ]}
                            />
                            <section>
                                <h2>{t('rule.pieces')}</h2>
                                <Quiet>{t('rule.pieces_text')}</Quiet>
                                <Heard label={t('search')}>{(id) => <Input id={id} type='search' placeholder={t('search')} value={search} onChange={(event) => setSearch(event.currentTarget.value)} />}</Heard>
                                {[{ family: '', all: [{ id: 'main', start: '', text: t('rule.main'), fixed: true }, { id: 'variable', start: '', text: t('rule.variable'), fixed: true }] }, ...read.pieces].map(({ family, all }) => {
                                    const found = all.filter((one) => wanted === '' || `${one.start} ${one.text}`.toLowerCase().includes(wanted));
                                    if (found.length === 0) return null;
                                    const said = found.filter((one) => now.pieces[one.id]).length;
                                    const list = (
                                        <ul className='startupx-list startupx-box'>
                                            {found.map((one) => (
                                                <li key={one.id} className='startupx-row'>
                                                    <span>
                                                        {one.start && <Code>{one.start}</Code>}
                                                        <Quiet><Says>{one.text}</Says></Quiet>
                                                    </span>
                                                    <Heard label={t('rule.for', { piece: one.start || one.text })}>
                                                        {(id) => (
                                                            <Select
                                                                id={id}
                                                                value={now.pieces[one.id] ?? ''}
                                                                onChange={(next) => {
                                                                    const { [one.id]: _, ...rest } = now.pieces;
                                                                    const said = String(next) as '' | 'open' | 'fixed' | 'never';
                                                                    change({ pieces: said ? { ...rest, [one.id]: said } : rest });
                                                                }}
                                                                options={[
                                                                    { value: '', label: t(one.fixed || now.rest === 'fixed' ? 'rule.as_fixed' : 'rule.as_open') },
                                                                    { value: 'open', label: t('rule.says_open') },
                                                                    { value: 'fixed', label: t('rule.says_fixed') },
                                                                    ...(one.id === 'main' || one.id === 'variable' ? [] : [{ value: 'never', label: t('rule.says_never') }]),
                                                                ]}
                                                            />
                                                        )}
                                                    </Heard>
                                                </li>
                                            ))}
                                        </ul>
                                    );
                                    return family === '' || wanted !== '' || read.pieces.length === 1 ? (
                                        <div key={family}>{list}</div>
                                    ) : (
                                        <details key={family} className='startupx-fold'>
                                            <summary>
                                                {t(`family.${family}`)}
                                                {said > 0 && <span className='startupx-count'>{said}</span>}
                                            </summary>
                                            {list}
                                        </details>
                                    );
                                })}
                            </section>
                            <Never now={now.never} onChange={(never) => change({ never })} />
                        </>
                    )}
                    <Quiet>{t('rule.above')}</Quiet>
                </>
            )}
            {draft && (
                <Save
                    busy={busy}
                    onUndo={() => {
                        setDraft(null);
                        onDirty(false);
                    }}
                    onSave={() => void act('put', now)}
                />
            )}
        </>
    );
}

function Never({ now, onChange }: { now: string[]; onChange: (never: string[]) => void }) {
    const { t } = useWords();
    const [text, setText] = useState(now.join('\n'));
    // Taken back below: the field follows.
    useEffect(() => setText((mine) => (read(mine).join('\n') === now.join('\n') ? mine : now.join('\n'))), [now]);
    return (
        <Field label={t('rule.never')} help={t('rule.never_text')}>
            {(id) => (
                <TextArea
                    id={id}
                    dir='ltr'
                    rows={4}
                    spellCheck={false}
                    value={text}
                    onChange={(event) => {
                        setText(event.currentTarget.value);
                        onChange(read(event.currentTarget.value));
                    }}
                />
            )}
        </Field>
    );
}
const read = (text: string) => [...new Set(text.split(/\s+/).filter((one) => one.length > 1))];

/** Sets for everybody. */
function Sets({ data }: { data: Whole }) {
    const { t } = useWords();
    const client = useQueryClient();
    const { data: read_, error, refetch } = useQuery({ queryKey: ['startupx', 'admin', 'presets'], queryFn: () => get<{ presets: Shared[] }>(`${ADMIN}/presets`) });
    const [edit, setEdit] = useState<Shared | 'new' | null>(null);
    const done = () => client.invalidateQueries({ queryKey: ['startupx', 'admin', 'presets'] });
    if (!read_) return <Pending error={error} again={() => void refetch()} />;
    const forget = async (id: number) => {
        try {
            await send('delete', `${ADMIN}/presets/${id}`);
            await done();
        } catch (cause) {
            toast.error(why(cause));
        }
    };
    return (
        <>
            {read_.presets.length === 0 ? (
                <Empty title={t('admin.sets_none')}>
                    <Quiet>{t('admin.sets_text')}</Quiet>
                    <Button onClick={() => setEdit('new')}>{t('admin.set_new')}</Button>
                </Empty>
            ) : (
                <>
                    <div className='startupx-line'>
                        <Quiet>{t('admin.sets_text')}</Quiet>
                        <Button onClick={() => setEdit('new')}>{t('admin.set_new')}</Button>
                    </div>
                    <ul className='startupx-list startupx-box'>
                        {read_.presets.map((one) => (
                            <li key={one.id} className='startupx-row'>
                                <span>
                                    <bdi className='startupx-strong'>{one.name}</bdi>
                                    <Quiet>{one.about}</Quiet>
                                </span>
                                <bdi className='startupx-quiet'>{one.egg_name ?? t(`family.${one.family}`)}</bdi>
                                <span className='startupx-buttons'>
                                    <button type='button' className='startupx-link' onClick={() => setEdit(one)} aria-label={t('change_piece', { piece: one.name })}>
                                        {t('change')}
                                    </button>
                                    <button type='button' className='startupx-link' onClick={() => void forget(one.id)} aria-label={t('var.delete_of', { name: one.name })}>
                                        {t('delete')}
                                    </button>
                                </span>
                            </li>
                        ))}
                    </ul>
                </>
            )}
            {edit && <EditSet one={edit === 'new' ? null : edit} data={data} onClose={() => setEdit(null)} onDone={done} />}
        </>
    );
}

const families = ['java', 'node', 'python', 'rust', 'source', 'ark', 'valheim', 'palworld', 'terraria'];

function EditSet({ one, data, onClose, onDone }: { one: Shared | null; data: Whole; onClose: () => void; onDone: () => Promise<void> }) {
    const { t } = useWords();
    const [draft, setDraft] = useState({ name: one?.name ?? '', about: one?.about ?? '', family: one?.family ?? 'java', egg: one?.egg ?? 0, text: one?.pieces.join('\n') ?? '' });
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState<string | null>(null);
    const set = (next: Partial<typeof draft>) => setDraft((now) => ({ ...now, ...next }));
    const save = async () => {
        setBusy(true);
        try {
            await send(one ? 'put' : 'post', `${ADMIN}/presets${one ? `/${one.id}` : ''}`, { ...draft, egg: draft.egg || null });
            saved();
            await onDone();
            onClose();
        } catch (cause) {
            setTrouble(why(cause));
            setBusy(false);
        }
    };
    const eggs = data.eggs.filter((egg) => egg.family === draft.family);
    return (
        <Ask
            title={t(one ? 'admin.set_change' : 'admin.set_new')}
            wide
            busy={busy}
            onClose={onClose}
            footer={
                <>
                    <Button isSecondary disabled={busy} onClick={onClose}>
                        {t('cancel')}
                    </Button>
                    <Button isLoading={busy} disabled={!draft.name.trim() || !draft.text.trim()} onClick={() => void save()}>
                        {t('save')}
                    </Button>
                </>
            }
        >
            <Field label={t('sets.name')}>{(id) => <Input id={id} autoFocus maxLength={60} value={draft.name} onChange={(event) => set({ name: event.currentTarget.value })} />}</Field>
            <Field label={t('admin.set_about')}>{(id) => <Input id={id} maxLength={300} value={draft.about} onChange={(event) => set({ about: event.currentTarget.value })} />}</Field>
            <div className='startupx-fields'>
                <Field label={t('admin.set_family')}>{(id) => <Select id={id} value={draft.family} onChange={(next) => set({ family: String(next), egg: 0 })} options={families.map((value) => ({ value, label: t(`family.${value}`) }))} />}</Field>
                <Field label={t('admin.egg')}>{(id) => <Select id={id} value={String(draft.egg)} onChange={(next) => set({ egg: Number(next) })} options={[{ value: '0', label: t('admin.eggs_all') }, ...eggs.map((egg) => ({ value: String(egg.id), label: egg.name }))]} />}</Field>
            </div>
            <Field label={t('admin.set_pieces')} help={t('admin.set_pieces_text')}>
                {(id) => <TextArea id={id} dir='ltr' rows={8} spellCheck={false} value={draft.text} onChange={(event) => set({ text: event.currentTarget.value })} />}
            </Field>
            <Wrong>{trouble}</Wrong>
        </Ask>
    );
}

function Settings({ data, onDirty }: { data: Whole; onDirty: (dirty: boolean) => void }) {
    const { t } = useWords();
    const client = useQueryClient();
    const [draft, setDraft] = useState<Whole['options'] | null>(null);
    const [busy, setBusy] = useState(false);
    const now = draft ?? data.options;
    const change = (next: Partial<Whole['options']>) => {
        setDraft({ ...now, ...next });
        onDirty(true);
    };
    const save = async () => {
        setBusy(true);
        try {
            await send('put', `${ADMIN}/options`, now);
            await client.invalidateQueries({ queryKey: ['startupx', 'admin'] });
            setDraft(null);
            onDirty(false);
        } catch (cause) {
            toast.error(why(cause));
        }
        setBusy(false);
    };
    return (
        <>
            <section className='startupx-box startupx-stack'>
                <Field label={t('set_minutes')} help={t('set_minutes_text')}>
                    {(id) => <NumberInput id={id} min={1} max={30} value={now.minutes} onValueChange={(minutes) => change({ minutes: Number(minutes) || 1 })} />}
                </Field>
                <Field label={t('set_keep')} help={t('set_keep_text')}>
                    {(id) => <NumberInput id={id} min={7} max={3650} value={now.keep} onValueChange={(keep) => change({ keep: Number(keep) || 7 })} />}
                </Field>
                <Choices
                    label={t('set_removed')}
                    now={now.removed}
                    onChange={(removed) => change({ removed })}
                    all={[
                        { id: 'keep', name: t('set_removed_keep'), text: t('set_removed_keep_text') },
                        { id: 'original', name: t('set_removed_original'), text: t('set_removed_original_text') },
                    ]}
                />
            </section>
            {draft && (
                <Save
                    busy={busy}
                    onUndo={() => {
                        setDraft(null);
                        onDirty(false);
                    }}
                    onSave={() => void save()}
                />
            )}
        </>
    );
}
