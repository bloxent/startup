import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { type ReactElement, Suspense } from 'react';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import type { Checked, Whole } from '../src/api';
import Page from '../src/Page';
import { Before, Beside } from '../src/Near';
import Trial from '../src/Trial';
import Admin from '../src/Admin';
// What the real addresses answered (tests/dump.php), so that page and panel cannot drift apart unseen.
import real from './page.json';
import { answers, calls, go, ofServer, said } from './sdk';

const at = '/api/client/servers/server-uuid/extensions/startup';
const copy = () => structuredClone(real) as unknown as { whole: Whole; check: Checked; shelf: unknown; known: unknown[]; history: unknown };
const page = window as any;
let all = copy();
/** The panel's look at a draft, as far as the page needs it: every piece it knows, and the one trouble while it is there. */
const look = ({ pieces }: { pieces: string[] }): Checked => ({
    pieces: pieces.map((raw) => all.check.pieces.find((one) => one.raw === raw) ?? { ...all.check.pieces[0]!, raw, shown: raw, value: raw.replace(/^-Xmx/, ''), names: [] }),
    text: `java ${pieces.join(' ')}`,
    found: pieces.includes('-Xmx6G') ? all.check.found : [],
});
beforeEach(() => {
    all = copy();
    calls.length = said.length = 0;
    page.PterodactylUser = { language: 'en' };
    page.SiteConfiguration = { extensions: [] };
    page.matchMedia = () => ({ matches: true, addEventListener() {}, removeEventListener() {} });
    page.ResizeObserver = class {
        observe() {}
        disconnect() {}
    };
    Element.prototype.scrollIntoView = () => {};
    localStorage.clear();
    go({ to: '/server/abc/start-command' });
    ofServer.meta = {};
    Object.keys(answers).forEach((key) => delete answers[key]);
    Object.assign(answers, {
        [`get ${at}`]: () => all.whole,
        [`post ${at}/check`]: look,
        [`get ${at}/shelf`]: all.shelf,
        [`get ${at}/presets`]: { known: all.known, kept: [{ id: 3, name: 'Mine', about: '', pieces: ['-XX:+UseG1GC'], mine: true, egg: null }], keeps: 50 },
        [`get ${at}/variables`]: { variables: [{ name: 'MY_KEY', value: null, secret: true, at: 1, used: false, why: null }] },
        [`get ${at}/history`]: all.history,
        [`get ${at}/trial`]: () => ({ trial: all.whole.trial }),
    });
});
afterEach(cleanup);
const show = (what: ReactElement) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><Suspense>{what}</Suspense></QueryClientProvider>);
const press = (name: string | RegExp, where: HTMLElement = document.body) => fireEvent.click(within(where).getByRole('button', { name }));
const sent = (method: string, path = '') => calls.filter((one) => one.method === method && one.url === at + path);
const box = () => screen.getByRole('dialog');

describe('the pieces', () => {
    it('each says in words what it does, and what is wrong stands with it', async () => {
        show(<Page />);
        expect(await screen.findByText('The most memory the game may use.')).toBeTruthy();
        expect(screen.getAllByText(/6144 MB is more than the 4096 MB/).length).toBeGreaterThan(0);
        expect(document.querySelectorAll('.startupx-save')).toHaveLength(0);
        // Commands are read from the left in every language.
        expect([...document.querySelectorAll('code')].every((one) => one.closest('[dir=ltr]') !== null)).toBe(true);
    });
    it('a repair changes the draft, one step back takes it away, nothing is saved by it', async () => {
        show(<Page />);
        await screen.findByText('The most memory the game may use.');
        fireEvent.click(screen.getAllByRole('button', { name: /Repair/ })[0]!);
        await waitFor(() => expect(document.body.textContent).toContain('-Xmx3413M'));
        expect(screen.queryByText(/6144 MB is more/)).toBeNull();
        press('Undo');
        await waitFor(() => expect(screen.getAllByText(/6144 MB is more/).length).toBeGreaterThan(0));
        expect([sent('put'), sent('post', '/trial')]).toEqual([[], []]);
    });
    it('a piece is taken out, and the change goes out as a trial', async () => {
        show(<Page />);
        await screen.findByText('The most memory the game may use.');
        press('Take out nogui');
        await screen.findByText('1 change, not saved yet');
        fireEvent.click(document.querySelector('.startupx-save')!.querySelectorAll('button')[2]!);
        press('Start the trial', box());
        await waitFor(() => expect(sent('post', '/trial')).toHaveLength(1));
        expect(sent('post', '/trial')[0]!.data).toEqual({ seen: all.whole.seen, pieces: ['-Xmx6G', '-XX:+UseG1GC', '-jar {{SERVER_JARFILE}}'], image: null, minutes: 5 });
        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
    });
    it('or is only saved; what the panel refuses stands in the box', async () => {
        show(<Page />);
        await screen.findByText('The most memory the game may use.');
        press('Take out nogui');
        await screen.findByText('1 change, not saved yet');
        fireEvent.click(document.querySelector('.startupx-save')!.querySelectorAll('button')[2]!);
        fireEvent.click(within(box()).getByRole('radio', { name: /Just save/ }));
        answers[`put ${at}`] = Object.assign(new Error('x'), { response: { data: { word: 'changed', message: 'Somebody changed it meanwhile.' } } });
        press('Save', box());
        expect(await within(box()).findByText('Somebody changed it meanwhile.')).toBeTruthy();
        delete answers[`put ${at}`];
        press('Save', box());
        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
    });
    it('what is fixed cannot be touched and says why', async () => {
        show(<Page />);
        await screen.findByText('The most memory the game may use.');
        expect(screen.queryByRole('button', { name: /Take out -jar/ })).toBeNull();
        expect(document.querySelectorAll('.startupx-fixed').length).toBeGreaterThan(0);
    });
    it('the shelf is searched and a piece from it asks for its value', async () => {
        show(<Page />);
        await screen.findByText('The most memory the game may use.');
        press('Add a piece');
        fireEvent.change(await within(box()).findByRole('searchbox'), { target: { value: 'memory the game may use' } });
        fireEvent.click(box().querySelector('.startupx-choice')!);
        expect(box().querySelector('input')).toBeTruthy();
    });
    it('who may only look finds no button that changes', async () => {
        all.whole.can = { ...all.whole.can, change: false, original: false, own: false, image: false };
        show(<Page />);
        await screen.findByText('The most memory the game may use.');
        for (const name of [/Take out/, /^Change/, /Add a piece/, /Repair/]) expect(screen.queryAllByRole('button', { name })).toEqual([]);
    });
    it('closed: one calm sentence, and nothing to change', async () => {
        all.whole.can = { ...all.whole.can, opened: false, stop: false, change: false, original: false, own: false, image: false };
        show(<Page />);
        await screen.findByText('The most memory the game may use.');
        expect(screen.getAllByText(/Only administrators can change the start command here/)).toHaveLength(1);
        expect(screen.queryByText(/but not change it/)).toBeNull();
        expect(screen.getAllByText(/6144 MB is more/).length).toBeGreaterThan(0);
        for (const name of [/Take out/, /^Change/, /Add a piece/, /Repair/]) expect(screen.queryAllByRole('button', { name })).toEqual([]);
    });
    it('a piece of another extension says whose it is, and stays', async () => {
        all.whole.fronts = [{ id: 'palworld', title: 'Palworld', raw: '[ -f .palworld/door.sh ] && bash .palworld/door.sh', state: 'on', out: false }];
        show(<Page />);
        expect(await screen.findByText('A piece of the extension Palworld')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Take out Palworld' })).toBeNull();
    });
    it('left behind, an administrator takes it out', async () => {
        all.whole.fronts = [{ id: 'palworld', title: 'Palworld', raw: 'x', state: 'gone', out: true }];
        show(<Page />);
        fireEvent.click(await screen.findByRole('button', { name: 'Take out Palworld' }));
        await waitFor(() => expect(calls.some((one) => one.method === 'delete' && one.url === `/api/admin/extensions/startup/servers/${all.whole.id}/front/palworld`)).toBe(true));
    });
    it('a command we cannot take apart is shown and left alone', async () => {
        all.whole = { ...all.whole, family: null, line: { ...all.whole.line, program: null, pieces: [], text: '$(cat start)' } };
        show(<Page />);
        await waitFor(() => expect(document.body.textContent).toContain('$(cat start)'));
        expect(sent('post', '/check')).toEqual([]);
    });
});

describe('the other parts', () => {
    it.each(['sets', 'variables', 'record'])('%s opens and shows what is there', async (tab) => {
        go({ to: '/server/abc/start-command', search: { tab } });
        show(<Page />);
        const has = { sets: 'Mine', variables: 'MY_KEY', record: 'anna' }[tab]!;
        await waitFor(() => expect(document.querySelector('#startupx-panel')?.textContent).toContain(has));
    });
    it('Arabic goes from the right, the command from the left', async () => {
        page.PterodactylUser = { language: 'ar' };
        show(<Page />);
        await waitFor(() => expect(document.querySelector('.startupx-page')?.getAttribute('dir')).toBe('rtl'));
        await waitFor(() => expect(document.querySelectorAll('code').length).toBeGreaterThan(3));
        expect([...document.querySelectorAll('code')].every((one) => one.closest('[dir]')?.getAttribute('dir') === 'ltr')).toBe(true);
        expect(document.body.textContent).not.toMatch(/\b[a-z]+[._][a-z_]+\.[a-z]+\b(?=$)/);
    });
    it('a trial that went back says why and shows the log', () => {
        const now = Math.floor(Date.now() / 1000);
        const trial = { id: 1, phase: 'over', result: 'back', why: 'ended', user: 'anna', was_on: true, minutes: 5, asked_at: now - 60, began_at: now - 50, up_at: null, ended_at: now, took: null, said: 'flag', log: 'Unrecognized VM option', closed: false, command: 'java', raw: ['-Xmx1G'], now } as const;
        show(<Trial uuid='server-uuid' aside={false} trial={{ ...trial, raw: [...trial.raw] }} mayStop onOver={() => {}} />);
        expect(document.body.textContent).toContain('Unrecognized VM option');
        expect(document.body.textContent).not.toMatch(/(log|trial|why)\.\w/);
        press('Close');
        expect(document.querySelector('.startupx-trial')).toBeNull();
    });
    it('near the console only when there is something to say', async () => {
        ofServer.meta = { extensions: { startup: { bad: 0, trial: null } } };
        const { unmount } = show(<Before />);
        expect(document.querySelector('.startupx-near')).toBeNull();
        unmount();
        ofServer.meta = { extensions: { startup: { bad: 2, trial: null } } };
        show(<><Before /><Beside /></>);
        await waitFor(() => expect(document.querySelectorAll('.startupx-near')).toHaveLength(2));
    });
    it('administrators see who runs something else, and from there the way back', async () => {
        go({ to: '/admin/startup' });
        answers['get /api/admin/extensions/startup'] = { open: false, eggs: [{ id: 1, name: 'Paper', family: 'java', servers: 2, other: 1, own: false }], other: 1, trials: 0, options: { minutes: 5, keep: 365, removed: 'keep' } };
        answers['get /api/admin/extensions/startup/servers'] = { count: 1, page: 1, rows: [{ id: 7, uuid: 'u', short: 'abcd', name: 'Oak', owner: 'anna', egg: 'Paper', command: 'java -Xmx9G -jar x.jar', original: 'java -jar x.jar', left: [], here: true, by: 'anna', at: 1700000000, what: 'saved' }] };
        show(<Admin />);
        await waitFor(() => expect(screen.getAllByRole('tab').length).toBe(4));
        expect(await screen.findByText(/Oak/)).toBeTruthy();
        expect(document.body.textContent).toContain('-Xmx9G');
        expect(document.body.textContent).toContain('only administrators change them');
    });
});

describe('what goes out with it', () => {
    const texts = import.meta.glob(['../*.{md,json}', '../LICENSE', '../{src,php,routes,resources,database}/**/*.{ts,tsx,css,php,json}'], { query: '?raw', import: 'default', eager: true }) as Record<string, string>;
    const pictures = Object.keys(import.meta.glob('../art/*.{webp,png,svg}'));

    it('has no gap that was meant to be filled', () => {
        expect(Object.keys(texts)).toContain('../README.md');
        expect(Object.keys(texts).length).toBeGreaterThan(40);
        expect(Object.entries(texts).filter(([, text]) => /@@|\bTODO\b|\bTBD\b|[Ll]orem ipsum/.test(text)).map(([name]) => name)).toEqual([]);
    });

    it('shows its pictures where the website looks for them, and each of them is there', () => {
        const readme = texts['../README.md']!;
        const part = readme.split('## Every feature in pictures')[1]!.split(/\n## /)[0]!;
        const shown = [...readme.matchAll(/art\/[\w-]+\.\w+/g)].map(([name]) => name);
        expect([...part.matchAll(/art\/[\w-]+\.webp/g)].length).toBeGreaterThan(8);
        expect(shown.filter((name) => !pictures.includes(`../${name}`))).toEqual([]);
    });
});
