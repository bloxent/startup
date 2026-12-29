import { http, httpErrorToHuman } from '@pterodactyl/sdk';
import { queryOptions } from '@tanstack/react-query';

export const ADMIN = '/api/admin/extensions/startup';
export const at = (uuid: string) => `/api/client/servers/${uuid}/extensions/startup`;

export type Zone = 'vm' | 'main' | 'args';
export type Shape = '' | '=' | '_' | '|' | '+';
export interface Piece {
    /** As it stands in the command, to the letter. This is what goes back to the panel. */
    raw: string;
    id: string;
    zone: Zone;
    on: boolean;
    text: string;
    shown: string;
    value: string | null;
    shape: Shape | null;
    type: string;
    start: string | null;
    fixed: 'shell' | 'hidden' | 'rule' | null;
    main: boolean;
    names: string[];
}
export interface Found {
    level: 'bad' | 'look';
    word: string;
    text: string;
    at: number[];
    fix: string[] | null;
}
export interface Checked {
    pieces: Piece[];
    text: string;
    found: Found[];
}
export interface Line {
    before: string;
    after: string;
    program: string | null;
    pieces: Piece[];
    text: string;
}
export interface Name {
    name: string;
    kind: 'panel' | 'egg' | 'own';
    label: string;
    value: string | null;
    plain: boolean;
    editable: boolean;
}
export interface Trial {
    id: number;
    phase: 'begin' | 'starting' | 'up' | 'back' | 'over';
    result: 'good' | 'back' | 'stopped' | 'outside' | 'state' | null;
    why: string | null;
    user: string;
    was_on: boolean;
    minutes: number;
    asked_at: number;
    began_at: number | null;
    up_at: number | null;
    ended_at: number | null;
    took: number | null;
    said: string | null;
    log: string | null;
    closed: boolean;
    command: string | null;
    raw: string[] | null;
    now: number;
}
export interface Front {
    id: string;
    title: string;
    raw: string;
    state: 'on' | 'off' | 'gone';
}
export interface Whole {
    seen: string;
    family: string | null;
    can: Record<'opened' | 'stop' | 'change' | 'original' | 'image' | 'own' | 'power' | 'files' | 'words' | 'save' | 'trial', boolean>;
    stops: { word: string; text: string } | null;
    /** The panel's own number of the server. */
    id: number;
    fronts: (Front & { out: boolean })[];
    line: Line;
    original: Line & { same: boolean; moved: boolean };
    memory: number;
    heap: number;
    java: number | null;
    image: string;
    images: { label: string; image: string; java: number | null }[];
    names: Name[];
    ports: number[];
    minutes: number;
    variables: { most: number };
    trial: Trial | null;
    now: number;
}
export interface Shelved {
    id: string;
    start: string;
    shape: Shape;
    type: string;
    zone: Zone;
    kind: 'gc' | 'tune' | null;
    text: string;
    quote: string | null;
}
export interface Known {
    id: string;
    pieces: string[];
    source: string | null;
    why: string | null;
    facts: { heap: number; limit: number; java: number; from: number };
}
export interface Kept {
    id: number;
    name: string;
    about: string;
    pieces: string[];
    mine: boolean;
    egg: number | null;
}
export interface Own {
    name: string;
    value: string | null;
    secret: boolean;
    at: number;
    used: boolean;
    why: string | null;
}
export interface Entry {
    id: number;
    at: number;
    user: string | null;
    what: string;
    facts: { name?: string; minutes?: number; before?: string | null };
    command: string | null;
    raw: string | null;
    image: string | null;
    other: boolean;
    now: boolean;
}
export interface Rules {
    open: boolean;
    trial: boolean;
    words: boolean;
    images: boolean;
    own: boolean;
    rest: 'open' | 'fixed';
    pieces: Record<string, 'open' | 'fixed' | 'never'>;
    never: string[];
}
export interface EggRules {
    id: number;
    name: string | null;
    startup: string | null;
    family: string | null;
    own: boolean;
    rules: Rules;
    pieces: { family: string; all: { id: string; start: string; shape: Shape; text: string; fixed: boolean }[] }[];
}
export interface Admin {
    open: boolean;
    eggs: { id: number; name: string; family: string | null; servers: number; other: number; own: boolean }[];
    other: number;
    trials: number;
    options: { minutes: number; keep: number; removed: 'keep' | 'original' };
}
export interface Other {
    id: number;
    uuid: string;
    short: string;
    name: string;
    owner: string | null;
    egg: string;
    command: string;
    original: string;
    left: Front[];
    here: boolean;
    by: string | null;
    at: number | null;
    what: string | null;
}
export interface Shared {
    id: number;
    name: string;
    about: string;
    family: string;
    egg: number | null;
    egg_name: string | null;
    pieces: string[];
}

export const get = async <T,>(url: string, params: Record<string, string | number | undefined> = {}): Promise<T> => (await http.get<T>(url, { params })).data;
export const send = async <T = { done: true },>(method: 'post' | 'put' | 'delete', url: string, data?: unknown): Promise<T> => (await http.request<T>({ method, url, data })).data;

export const wholeQuery = (uuid: string) => queryOptions({ queryKey: ['startupx', uuid, 'whole'], queryFn: () => get<Whole>(at(uuid)) });

const answer = (error: unknown) => (error as { response?: { data?: { word?: string; message?: string } } } | null)?.response?.data;
export const wordOf = (error: unknown): string | undefined => answer(error)?.word;
/** Our own sentence if there is one, else the panel's. */
export const why = (error: unknown): string => (answer(error)?.word && answer(error)?.message) || httpErrorToHuman(error as Error);

/** How a piece is written with this value. The panel looks at it again and refuses what does not fit. */
export function written(piece: { start: string | null; shape: Shape | null }, value: string, on = true, quote: string | null = null): string {
    const said = quote ? `${quote}${value}${quote}` : value;
    switch (piece.shape) {
        case '+':
            return `-XX:${on ? '+' : '-'}${piece.start}`;
        case '=':
            return `${piece.start}${value}`;
        case '|':
            return `${piece.start}=${value}`;
        case '_':
            return `${piece.start} ${said}`;
        default:
            return piece.start ?? value;
    }
}

/** What is only here and what is only there. The same piece twice counts twice. */
export function between(before: string[], after: string[]): { gone: string[]; come: string[] } {
    const left = [...before];
    const come = after.filter((one) => {
        const at = left.indexOf(one);
        if (at >= 0) left.splice(at, 1);
        return at < 0;
    });
    return { gone: left, come };
}
