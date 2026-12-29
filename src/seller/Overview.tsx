import { Button } from '@pterodactyl/sdk';
import type { Front } from '../api';
import { Dot, Quiet } from '../parts';
import type { SellerTab } from '../Seller';
import { Bars } from '../Share';
import { useWords } from '../words';

type Tone = 'good' | 'wait' | 'bad' | 'quiet';

/** What is taken, what is left, and what comes first for somebody who starts. */
export default function Overview({ front, open }: { front: Front; open: (tab: SellerTab, more?: Record<string, string | number>) => void }) {
    const { t } = useWords();
    const { address, look } = front;
    const steps: { id: SellerTab; done: boolean; name: string }[] = [
        { id: 'look', done: look.name !== '' && look.logo !== null, name: t('first.look') },
        { id: 'plans', done: front.plans.length > 0, name: t('first.plans') },
        { id: 'people', done: front.people.length + front.invited.length > 0, name: t('first.people') },
        { id: 'servers', done: front.servers.length > 0, name: t('first.servers') },
    ];
    const count = (state: string) => front.servers.filter((one) => one.step === 'ready' && one.state === state).length;
    const facts: { name: string; value: number; tone: Tone }[] = [
        { name: t('facts.open'), value: count('open'), tone: 'good' },
        { name: t('facts.paused'), value: count('seller') + count('host'), tone: 'bad' },
        { name: t('facts.people'), value: front.people.length, tone: 'quiet' },
    ];
    return (
        <>
            {front.state === 'open' && steps.some((one) => !one.done) && (
                <section className='rese-box'>
                    <h2>{t('first.title')}</h2>
                    <ul className='rese-list'>
                        {steps.map((one) => (
                            <li key={one.id} className='rese-row'>
                                <span className='rese-state'>
                                    <Dot tone={one.done ? 'good' : 'quiet'} />
                                    {one.name}
                                    {one.done && <span className='rese-hidden'>{t('first.done')}</span>}
                                </span>
                                {!one.done && (
                                    <span className='rese-end'>
                                        <Button isSecondary onClick={() => open(one.id)}>
                                            {t('first.go')}
                                        </Button>
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            <section className='rese-box'>
                <h2>{t('share.title')}</h2>
                <Bars share={front.share} />
                <Quiet>{t('share.text')}</Quiet>
            </section>
            <section className='rese-box'>
                <h2>{t('facts.title')}</h2>
                <ul className='rese-list'>
                    {facts.map((one) => (
                        <li key={one.name} className='rese-row'>
                            <span className='rese-state'>
                                <Dot tone={one.tone} />
                                {one.name}
                            </span>
                            <b className='rese-end'>{one.value}</b>
                        </li>
                    ))}
                    <li className='rese-row'>
                        <span className='rese-state'>
                            <Dot tone={address?.state === 'ready' ? 'good' : address ? (address.state === 'lost' ? 'bad' : 'wait') : 'quiet'} />
                            <bdi>{address?.name ?? t('facts.no_address')}</bdi>
                        </span>
                        <span className='rese-end'>
                            <Button isSecondary onClick={() => open('look')}>
                                {t('facts.address')}
                            </Button>
                        </span>
                    </li>
                </ul>
            </section>
        </>
    );
}
