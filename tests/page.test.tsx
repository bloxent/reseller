// The pages without a browser: every one of them in seven languages, and what the buttons send. npx vitest run --config tests/vitest.config.mjs
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { readFileSync } from 'node:fs';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import Admin from '../src/Admin';
import { ADMIN, MINE, type Front, type Overview, type Server } from '../src/api';
import Help from '../src/Help';
import { News } from '../src/Near';
import { palette } from '../src/palette';
import Seller from '../src/Seller';
import { answers, calls, go, said } from './sdk';

const now = Math.floor(Date.now() / 1000);
const size = { memory: 2048, cpu: 100, disk: 10240, ports: 0, databases: 1, backups: 1 };
const server = (id: number, name: string, more: Partial<Server> = {}): Server => ({ id, short: `s${id}`, name, person: 5, owner: 'cara', mine: false, plan: 3, egg: 'Paper', size, step: 'ready', state: 'open', held: false, reason: '', since: null, problem: null, address: 'play.test:25565', made: now - 9000, ...more });
const limits = { memory: 8192, cpu: 400, disk: 40960, servers: 9, ports: 2, databases: null, backups: 4 };
const taken = { memory: 4096, cpu: 200, disk: 20480, servers: 5, ports: 0, databases: 2, backups: 2 };
const look = { name: 'Shop A', colour: '#e08a3c', ground: '#2c2b45', logo: '/look-files/aa', icon: null, logo_id: 'a'.repeat(40), icon_id: null, support: 'help@shop.test', help: 'Mondays' };
const address = { name: 'play.shop.test', looking: false, state: 'waiting' as const, problem: 'text', text: { name: '_bloxent.play.shop.test', value: 'bloxent=abc' }, alias: null, addresses: ['203.0.113.7', '2001:db8::7'], nodes: 1 };
const front = (more: Partial<Front> = {}): Front => ({
    state: 'open',
    reason: '',
    version: 4,
    share: { limits, taken },
    look,
    address,
    main: 'https://panel.test',
    eggs: [
        { id: 1, name: 'Paper', images: [{ name: 'Java 21', image: 'img:21' }, { name: 'Java 17', image: 'img:17' }], fields: [{ env: 'VERSION', name: 'Version', help: 'Which one', value: 'latest', kind: 'text', needed: true }, { env: 'EULA', name: 'Eula', help: '', value: '1', kind: 'switch', needed: false }, { env: 'MODE', name: 'Mode', help: '', value: 'a', kind: 'choice', options: ['a', 'b'], needed: false }] },
        { id: 2, name: 'Rust', images: [{ name: 'Rust', image: 'img:r' }], fields: [] },
    ],
    plans: [{ id: 3, name: 'Small', text: 'To begin', size, eggs: [1], version: 1 }],
    servers: [server(1, 'Alpha'), server(2, 'Beta', { state: 'seller', reason: 'Not paid' }), server(3, 'Gamma', { state: 'host' }), server(4, 'Delta', { step: 'failed', problem: 'There was no port left.' }), server(6, 'Zeta', { step: 'installing', state: 'busy' }), server(7, 'Eta', { mine: true, state: 'busy' })],
    people: [{ id: 5, name: 'cara', full: 'Cara C', email: 'cara@c.test', guest: false, ends: true, note: 'VIP', servers: 4, since: now - 90000 }, { id: 8, name: 'gus', full: '', email: 'gus@c.test', guest: true, ends: false, note: '', servers: 0, since: now }],
    invited: [{ id: 31, full: 'Ivy I', email: 'ivy@c.test', note: 'Met at work', since: now - 600 }],
    ...more,
});
const kinds = 'invited invited_again joined withdrawn removed parted making made failed paused opened held let_go resized renamed deleted plan_made plan_changed plan_dropped look domain domain_off domain_ready domain_lost domain_ok domain_no domain_gone given share state_open state_paused state_stopped moved taken wrote'.split(' ');
const log = { rows: kinds.map((what, id) => ({ id, side: (['seller', 'host', 'self'] as const)[id % 3]!, by: id % 2 ? 'sam' : null, what, facts: { name: 'cara', email: 'c@c.test', server: 'Alpha', reason: '', what: 'memory: 1 GB > 2 GB', domain: 'x.test', title: 'News', count: 2 }, at: now - id })), page: 1, pages: 2 };
const seller = (id: number, name: string, more = {}) => ({ id, user: { id: id + 100, name: name.toLowerCase(), email: `${name}@x.test` }, name, logo: null, state: 'open' as const, reason: '', version: 2, eggs: [1], nodes: [1], sender: null, domain: null, domain_state: null, source: null, share: { limits, taken }, people: 2, since: now - 5000, ...more });
const overview: Overview = { sellers: [seller(1, 'Shop'), seller(2, 'Other', { state: 'stopped', reason: 'invoice', source: 'shop:1' })], eggs: Array.from({ length: 12 }, (_, id) => ({ id: id + 1, name: `Egg ${id + 1}`, group: 'Games' })), nodes: [{ id: 1, name: 'n1', public: true }], counts: { sellers: 2, people: 4, servers: 6, waiting: 1, addresses: 1 } };
const problems = ['dns_silent', 'text', 'way_missing', 'way_wrong', 'way_extra', 'way_unknown', 'way_no_place', 'certificate', 'closed', 'elsewhere'];
const page = window as any;
beforeEach(() => {
    calls.length = said.length = 0;
    page.PterodactylUser = { language: 'en' };
    page.matchMedia = () => ({ matches: true, addEventListener() {}, removeEventListener() {} });
    Element.prototype.scrollIntoView = () => {};
    go({ to: '/account/customers' });
    Object.keys(answers).forEach((one) => delete answers[one]);
    Object.assign(answers, {
        [`get ${MINE}`]: front(),
        [`get ${MINE}/role`]: { role: 'customer' },
        [`get ${MINE}/help`]: { name: 'Shop A', support: 'https://shop.test/help', help: 'Mondays', messages: [{ id: 1, title: 'News', text: 'We move.', at: now }], paused: [{ id: 's2', name: 'Beta', reason: 'Not paid', at: now }] },
        [`get ${MINE}/log`]: log,
        [`get ${MINE}/use`]: { use: { 1: { state: 'running', memory: 512, cpu: 12, disk: 900 }, 2: null } },
        [`get ${MINE}/messages`]: { messages: [{ id: 1, title: 'News', text: 'We move.', many: 2, all: true, letter: true, going: false, at: now }, { id: 2, title: 'More', text: 'x', many: 1, all: false, letter: false, going: false, at: now }] },
        [`post ${MINE}/look/letter`]: { html: '<p>letter</p>' },
        [`get ${ADMIN}`]: overview,
        [`get ${ADMIN}/people`]: { people: [{ id: 9, name: 'nina', email: 'nina@x.test' }] },
        [`get ${ADMIN}/sellers/1`]: { servers: front().servers, people: front().people, invited: front().invited, log },
        [`get ${ADMIN}/addresses`]: { main: 'panel.test', targets: ['203.0.113.7'], options: { target: [], alias: '', approve: true, people: 500 }, proxy: true, captcha: true, sellers: problems.map((problem, id) => ({ id, name: 'Shop', domain: `p${id}.shop.test`, approved: false, state: 'proved', problem, nodes: [{ id: 1, name: 'n1', open: false }] })) },
        [`get ${ADMIN}/extensions`]: { extensions: [{ id: 'lag', name: 'Lag', shown: true, usual: false }, { id: 'news', name: 'News', shown: false, usual: true }] },
    });
});
afterEach(cleanup);
const show = async (what: ReactNode) => {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false, gcTime: 0 } } });
    const all = render(<QueryClientProvider client={client}>{what}</QueryClientProvider>);
    await waitFor(() => expect(all.container.querySelector('[data-wait]')).toBeNull(), { timeout: 20_000 });
    await act(async () => void (await new Promise((done) => setTimeout(done, 30))));
    return all;
};
const press = async (name: string | RegExp, at: { getAllByRole: typeof screen.getAllByRole } = screen) => {
    await act(async () => {
        fireEvent.click(at.getAllByRole('button', { name })[0]!);
        await new Promise((done) => setTimeout(done, 20));
    });
};
const type = (name: string | RegExp, value: string) => fireEvent.change(screen.getAllByLabelText(name)[0]!, { target: { value } });
const card = () => within(screen.getByRole('dialog'));
const changes = () => calls.filter((one) => one.method !== 'get' && !one.url.endsWith('/look/letter')).map(({ method, url, data }) => ({ method, url, data }));
/** Names of words that stand where the word should, and gaps nobody has filled. */
const holes = (at: HTMLElement) => (at.textContent ?? '').match(/\b(seller|sellers|servers|people|plans|look|address|web|log|preview|help|write|others|state|first|facts|share|bar|what|has|admin)\.[a-z_]+\b(?!\.test)|\{\{|undefined|NaN|\[object/g) ?? [];

describe('every page in every language', () => {
    for (const language of ['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans']) {
        it(language, async () => {
            page.PterodactylUser = { language };
            const all: [ReactNode, object][] = [...['overview', 'people', 'servers', 'plans', 'look', 'write', 'log'].map((tab): [ReactNode, object] => [<Seller />, { tab }]), ...['sellers', 'addresses', 'extensions'].map((tab): [ReactNode, object] => [<Admin />, { tab }]), [<Help />, {}], [<News />, {}]];
            for (const [what, search] of all) {
                go({ to: '/x', search });
                const { container, unmount } = await show(what);
                await waitFor(() => expect((container.textContent ?? '').length, JSON.stringify(search)).toBeGreaterThan(15), { timeout: 20_000 });
                expect(holes(container), JSON.stringify(search)).toEqual([]);
                expect([...container.querySelectorAll('button, a')].filter((one) => !(one.textContent?.trim() || one.getAttribute('aria-label')))).toEqual([]);
                if (language === 'ar') expect(container.querySelector('[dir=rtl]')).not.toBeNull();
                unmount();
            }
        });
    }
    it('every state of the share and of the address', async () => {
        for (const state of ['paused', 'stopped'] as const) {
            answers[`get ${MINE}`] = front({ state, reason: 'invoice' });
            const { container, unmount } = await show(<Seller />);
            expect(container.textContent).toContain('invoice');
            unmount();
        }
        for (const state of ['waiting', 'proved', 'ready', 'lost'] as const)
            for (const problem of state === 'ready' ? [null] : problems) {
                answers[`get ${MINE}`] = front({ address: { ...address, state, problem } });
                go({ to: '/x', search: { tab: 'look' } });
                const { container, unmount } = await show(<Seller />);
                expect(holes(container)).toEqual([]);
                unmount();
            }
    });
});

it('draws the preview in the colours the panel uses', () => {
    const kept = JSON.parse(readFileSync('tests/colours.json', 'utf8'));
    expect(Object.keys(kept).length).toBe(5);
    for (const [pair, colours] of Object.entries(kept)) expect(palette(...(pair.split(' ') as [string, string]))).toEqual(colours);
});

describe('what the buttons do', () => {
    const at = (tab: string, more = {}) => go({ to: '/account/customers', search: { tab, ...more } });
    it('invites', async () => {
        at('people');
        await show(<Seller />);
        await press('Invite a customer');
        type('E-mail address', ' new@c.test ');
        type('First name', 'New');
        type('Last name', 'One');
        await press('Send invitation');
        expect(changes()).toEqual([{ method: 'post', url: `${MINE}/people`, data: { email: 'new@c.test', first: 'New', last: 'One', language: 'en', note: '' } }]);
        expect(screen.queryByRole('dialog')).toBeNull();
    });
    it('sends an invitation again and withdraws it', async () => {
        at('people');
        await show(<Seller />);
        await press(/^Ivy I/);
        expect(card().getByText('not accepted yet')).toBeTruthy();
        await press('Send invitation again', card());
        await press(/^Ivy I/);
        await press('Withdraw invitation', card());
        expect(changes()).toEqual([{ method: 'post', url: `${MINE}/invitations/31/again`, data: {} }, { method: 'delete', url: `${MINE}/invitations/31`, data: {} }]);
    });
    it.each([true, false])('says before a customer is removed what becomes of the account (goes: %s)', async (ends) => {
        const all = front();
        answers[`get ${MINE}`] = front({ people: all.people.map((one) => ({ ...one, ends })) });
        at('people');
        await show(<Seller />);
        await press(/gus/);
        await press(ends ? 'Delete account' : 'Remove customer', card());
        expect(document.body.textContent).toContain(ends ? 'This cannot be undone.' : 'The account itself stays.');
        type(/^Type gus/, 'gus');
        await press(ends ? 'Delete account' : 'Remove customer', card());
        expect(changes()).toEqual([{ method: 'delete', url: `${MINE}/people/8`, data: { name: 'gus', account: ends } }]);
    });
    it('makes a server from a plan, and one of an own size', async () => {
        at('servers');
        await show(<Seller />);
        await press('New server');
        type('Name', 'New one');
        await press('Make server', card());
        const [one] = changes();
        expect(one).toMatchObject({ method: 'post', url: `${MINE}/servers`, data: { person: 5, egg: 1, plan: 3, name: 'New one', size, image: 'img:21', fields: { VERSION: 'latest', EULA: '1', MODE: 'a' } } });
        expect(one!.data.press).toMatch(/^[a-f0-9]{32}$/);
        await press('New server');
        type('For', '0');
        type('Kind', '2');
        type('Name', 'Mine');
        await press('Make server', card());
        expect(changes()[1]).toMatchObject({ data: { person: null, egg: 2, plan: null, image: 'img:r', fields: {}, size: { memory: 2048 } } });
    });
    it('keeps what was typed when it is refused', async () => {
        at('servers');
        await show(<Seller />);
        answers[`post ${MINE}/servers`] = new Error('no room');
        await press('New server');
        type('Name', 'New one');
        await press('Make server', card());
        expect(screen.getByRole('dialog').textContent).toContain('no room');
        expect(screen.getAllByLabelText('Name')[0]).toHaveProperty('value', 'New one');
        await press('Make server', card());
        const keys = changes().map((one) => one.data.press);
        expect(keys).toHaveLength(2);
        expect(keys[0]).toBe(keys[1]);
    });
    it('pauses with a reason, opens, changes and deletes', async () => {
        at('servers');
        await show(<Seller />);
        await press(/^Alpha/);
        expect(screen.getByRole('dialog').textContent).toContain('It is running');
        await press('Pause', card());
        type('Reason', 'Not paid');
        await press('Pause', card());
        await press(/^Beta/);
        await press('Open', card());
        await press(/^Alpha/);
        await press('Name and size', card());
        type('Name', 'Alpha 2');
        await press('Save', card());
        await press(/^Alpha/);
        await press('Delete', card());
        expect(card().getAllByRole('button', { name: 'Delete' })[0]).toHaveProperty('disabled', true);
        type(/^Type/, 'Alpha');
        await press('Delete', card());
        expect(changes()).toEqual([
            { method: 'post', url: `${MINE}/servers/1/pause`, data: { reason: 'Not paid' } },
            { method: 'post', url: `${MINE}/servers/2/open`, data: {} },
            { method: 'put', url: `${MINE}/servers/1`, data: { name: 'Alpha 2', size, before: size } },
            { method: 'delete', url: `${MINE}/servers/1`, data: { name: 'Alpha' } },
        ]);
    });
    it('does not open what the host has paused', async () => {
        at('servers');
        await show(<Seller />);
        await press(/^Gamma/);
        expect(card().queryByRole('button', { name: 'Open' })).toBeNull();
        expect(card().getByRole('button', { name: 'Delete' })).toHaveProperty('disabled', true);
    });
    it('saves a plan and deletes one', async () => {
        at('plans');
        await show(<Seller />);
        await press(/^Small/);
        type('Name', 'Tiny');
        await press('Save', card());
        await press(/^Small/);
        await press('Delete plan', card());
        await press('Delete plan', card());
        expect(changes()).toEqual([{ method: 'put', url: `${MINE}/plans/3`, data: { name: 'Tiny', text: 'To begin', size, eggs: [1], version: 1 } }, { method: 'delete', url: `${MINE}/plans/3`, data: {} }]);
    });
    it('shows the shop window while it is built, and saves only when told', async () => {
        at('look');
        const { container } = await show(<Seller />);
        const shop = () => container.querySelector('.rese-window') as HTMLElement;
        type('Name of your panel', 'Fresh Hosting');
        expect(shop().textContent).toContain('Fresh Hosting');
        fireEvent.change(screen.getAllByLabelText('Main colour')[1]!, { target: { value: '#112233' } });
        expect(shop().style.getPropertyValue('--shop-main')).toBe('#112233');
        await press('Panel');
        expect(shop().textContent).toContain('Alpha');
        await press('Letter');
        await act(async () => void (await new Promise((done) => setTimeout(done, 450))));
        const frame = shop().querySelector('iframe')!;
        expect([frame.getAttribute('sandbox'), frame.getAttribute('srcdoc')]).toEqual(['', '<p>letter</p>']);
        expect(changes()).toEqual([]);
        await press('Save');
        expect(changes()).toEqual([{ method: 'put', url: `${MINE}/look`, data: { version: 4, name: 'Fresh Hosting', colour: '#112233', ground: '#2c2b45', logo: 'a'.repeat(40), icon: null, support: 'help@shop.test', help: 'Mondays' } }]);
    });
    it('opens an own address only after a yes', async () => {
        at('addresses');
        await show(<Admin />);
        fireEvent.click(screen.getByRole('switch', { name: 'Allow p0.shop.test' }));
        await waitFor(() => expect(changes()).toHaveLength(1));
        fireEvent.click(screen.getByRole('switch', { name: 'Open only addresses I have approved' }));
        await waitFor(() => expect(changes()).toEqual([{ method: 'put', url: `${ADMIN}/sellers/0/domain`, data: { name: 'p0.shop.test', yes: true } }, { method: 'put', url: `${ADMIN}/options`, data: { approve: false } }]));
        expect(document.body.textContent).toContain('passwords too');
    });
    it('takes an address and gives it up', async () => {
        answers[`get ${MINE}`] = front({ address: null });
        at('look');
        const first = await show(<Seller />);
        type('Address', 'play.shop.test');
        await press('Use this address');
        first.unmount();
        answers[`get ${MINE}`] = front();
        await show(<Seller />);
        await press('Look now');
        await press('Give up address');
        await press('Give up address', card());
        expect(changes()).toEqual([{ method: 'put', url: `${MINE}/domain`, data: { name: 'play.shop.test', version: 4 } }, { method: 'post', url: `${MINE}/domain/look`, data: {} }, { method: 'delete', url: `${MINE}/domain`, data: { version: 4 } }]);
    });
    it('writes to some', async () => {
        at('write');
        await show(<Seller />);
        await press('New message');
        type('Title', 'Hi');
        type('Text', 'We move.');
        fireEvent.click(card().getByRole('radio', { name: 'Some customers' }));
        expect(card().getByRole('button', { name: 'Send' })).toHaveProperty('disabled', true);
        fireEvent.click(card().getByRole('checkbox', { name: 'Cara C' }));
        await press('Send', card());
        expect(changes()[0]).toMatchObject({ method: 'post', url: `${MINE}/messages`, data: { title: 'Hi', text: 'We move.', people: [5], letter: true } });
    });
    it('gives a share, pauses it and ends it', async () => {
        await show(<Admin />);
        await press('Give a share');
        await waitFor(() => screen.getByRole('button', { name: /^nina/ }));
        await press(/^nina/);
        fireEvent.click(card().getByRole('checkbox', { name: /^Egg 1\b/ }));
        type('Servers', '');
        await press('Give a share', card());
        expect(changes()[0]).toEqual({ method: 'post', url: `${ADMIN}/sellers`, data: { user: 9, limits: { memory: 16384, cpu: 800, disk: 102400, servers: null, ports: 10, databases: 10, backups: 20 }, eggs: [1], nodes: [], sender: null } });
        await press(/^Shop/);
        await press('Pause or open', card());
        fireEvent.click(card().getByRole('radio', { name: /^Paused with all servers/ }));
        type('Reason', 'invoice');
        await press('Save', card());
        await press(/^Shop/);
        await press('End the share', card());
        type(/^Type/, 'shop');
        await press('End the share', card());
        expect(changes().slice(1)).toEqual([{ method: 'post', url: `${ADMIN}/sellers/1/state`, data: { state: 'stopped', reason: 'invoice' } }, { method: 'delete', url: `${ADMIN}/sellers/1`, data: { name: 'shop' } }]);
    });
    it('keeps one server of a share paused', async () => {
        await show(<Admin />);
        await press(/^Shop/);
        fireEvent.click(await card().findByRole('switch', { name: 'Keep Alpha paused' }));
        await waitFor(() => expect(changes()).toEqual([{ method: 'put', url: `${ADMIN}/sellers/1/servers/1`, data: { held: true } }]));
    });
    it('switches another extension on for customers', async () => {
        go({ to: '/x', search: { tab: 'extensions' } });
        await show(<Admin />);
        fireEvent.click(screen.getByRole('switch', { name: /News/ }));
        await press('Save');
        expect(changes()).toEqual([{ method: 'put', url: `${ADMIN}/options`, data: { extensions: { news: true } } }]);
    });
    it('says when it cannot be loaded', async () => {
        answers[`get ${MINE}`] = new Error('away');
        const { container } = await show(<Seller />);
        expect(container.textContent).toContain('away');
        expect(screen.getByRole('button', { name: /again/i })).toBeTruthy();
    });
});
