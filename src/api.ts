import { http, httpErrorToHuman } from '@pterodactyl/sdk';

export const MINE = '/api/client/extensions/reseller';
export const ADMIN = '/api/admin/extensions/reseller';

export const THREE = ['memory', 'cpu', 'disk'] as const;
export const EXTRAS = ['ports', 'databases', 'backups'] as const;
export const PARTS = [...THREE, ...EXTRAS] as const;
export const AMOUNTS = ['memory', 'cpu', 'disk', 'servers', 'ports', 'databases', 'backups'] as const;
export type Part = (typeof PARTS)[number];
export type Size = Record<Part, number>;
export type What = (typeof AMOUNTS)[number];
export interface Share {
    limits: Record<What, number | null>;
    taken: Record<What, number>;
}
export interface EggField {
    env: string;
    name: string;
    help: string;
    value: string;
    kind: 'text' | 'number' | 'switch' | 'choice';
    options?: string[];
    needed: boolean;
}
export interface Egg {
    id: number;
    name: string;
    images: { name: string; image: string }[];
    fields: EggField[];
}
export interface Plan {
    id: number;
    name: string;
    text: string;
    size: Size;
    eggs: number[];
    version: number;
}
export interface Server {
    id: number;
    short: string | null;
    name: string;
    person: number | null;
    owner: string | null;
    mine: boolean;
    plan: number | null;
    egg: string | null;
    size: Size;
    step: 'making' | 'installing' | 'ready' | 'failed';
    state: 'open' | 'seller' | 'host' | 'busy';
    /** The host keeps it paused, whoever paused it first. */
    held: boolean;
    reason: string;
    since: number | null;
    problem: string | null;
    address: string | null;
    made: number;
}
export interface Person {
    id: number;
    name: string;
    full: string;
    email: string;
    guest: boolean;
    /** The account goes with them when they are removed. */
    ends: boolean;
    note: string;
    servers: number;
    since: number;
}
export interface Invited {
    id: number;
    full: string;
    email: string;
    note: string;
    since: number;
}
export interface Look {
    name: string;
    colour: string;
    ground: string;
    logo: string | null;
    icon: string | null;
    logo_id: string | null;
    icon_id: string | null;
    support: string;
    help: string;
}
export interface OwnAddress {
    name: string;
    /** The queue is looking at this moment. */
    looking: boolean;
    state: 'waiting' | 'proved' | 'ready' | 'lost';
    problem: string | null;
    text: { name: string; value: string };
    alias: string | null;
    addresses: string[];
    nodes: number;
}
export type State = 'open' | 'paused' | 'stopped';
export interface Front {
    state: State;
    reason: string;
    version: number;
    share: Share;
    look: Look;
    address: OwnAddress | null;
    main: string;
    eggs: Egg[];
    plans: Plan[];
    servers: Server[];
    people: Person[];
    invited: Invited[];
}
export type Use = { state: string; memory: number; cpu: number; disk: number } | null;
export interface LogRow {
    id: number;
    side: 'seller' | 'host' | 'self';
    by: string | null;
    what: string;
    facts: Record<string, string | number>;
    at: number;
}
export interface Help {
    name: string;
    support: string;
    help: string;
    messages: { id: number; title: string; text: string; at: number }[];
    paused: { id: string; name: string; reason: string; at: number | null }[];
}
export interface Seller {
    id: number;
    user: { id: number; name: string; email: string };
    name: string;
    logo: string | null;
    state: State;
    reason: string;
    version: number;
    eggs: number[];
    nodes: number[];
    sender: string | null;
    domain: string | null;
    domain_state: OwnAddress['state'] | null;
    source: string | null;
    share: Share;
    people: number;
    since: number;
}
export interface Overview {
    sellers: Seller[];
    eggs: { id: number; name: string; group: string }[];
    nodes: { id: number; name: string; public: boolean }[];
    counts: { sellers: number; people: number; servers: number; waiting: number; addresses: number };
}

/** The panel's word for people who read, ours where we refused. */
export function why(error: unknown): string {
    const said = (error as { response?: { data?: { message?: unknown; word?: unknown } } } | null)?.response?.data;
    return typeof said?.word === 'string' && typeof said.message === 'string' ? said.message : httpErrorToHuman(error);
}
export const get = async <T,>(path: string, params?: Record<string, string | number>) => (await http.get<T>(path, { params })).data;
export const key = () => [...crypto.getRandomValues(new Uint8Array(16))].map((byte) => byte.toString(16).padStart(2, '0')).join('');

export const roleQuery = { queryKey: ['rese', 'role'], queryFn: () => get<{ role: 'seller' | 'customer' | null }>(`${MINE}/role`), staleTime: 300_000, retry: false };
/** Asked again by itself only while something is on its way. */
const waits = (front?: Front) => (front?.servers.some((one) => one.step === 'making' || one.step === 'installing' || one.state === 'busy') || front?.address?.looking ? 6000 : front?.address && front.address.state !== 'ready' ? 30_000 : false);
export const frontQuery = { queryKey: ['rese', 'front'], queryFn: () => get<Front>(MINE), refetchInterval: ({ state }: { state: { data?: Front } }) => waits(state.data) };
export const helpQuery = { queryKey: ['rese', 'help'], queryFn: () => get<Help>(`${MINE}/help`), staleTime: 60_000, retry: false };
export const overviewQuery = { queryKey: ['rese-admin', 'overview'], queryFn: () => get<Overview>(ADMIN) };
/** What is left of an amount. null: no limit. */
export const left = (share: Share, what: What) => (share.limits[what] === null ? null : Math.max(0, share.limits[what] - share.taken[what]));
