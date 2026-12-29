import { toast } from '@pterodactyl/sdk';
import { useState } from 'react';
import { ADMIN, send, why, type Front } from './api';
import { Code, Quiet } from './parts';
import { useWords } from './words';

/** What our other extensions put before the command: whose it is, and that it stays. Left behind by one that is gone, an administrator takes it out here. */
export default function Fronts({ server, all, out, onDone }: { server: number; all: Front[]; out: boolean; onDone: () => Promise<unknown> | void }) {
    const { t } = useWords();
    const [busy, setBusy] = useState(false);
    if (all.length === 0) return null;
    const take = async (id: string) => {
        setBusy(true);
        try {
            await send('delete', `${ADMIN}/servers/${server}/front/${id}`);
            await onDone();
        } catch (cause) {
            toast.error(why(cause));
        }
        setBusy(false);
    };
    return (
        <ul className='startupx-blocks'>
            {all.map((one) => (
                <li key={one.id} className='startupx-block-card' data-front={one.id} data-tone={one.state === 'on' ? undefined : 'wait'}>
                    <div className='startupx-block-head'>
                        <Code>{one.raw}</Code>
                        {out && one.state !== 'on' && (
                            <button type='button' className='startupx-link' disabled={busy} onClick={() => void take(one.id)} aria-label={t('take_piece', { piece: one.title })}>
                                {t('take')}
                            </button>
                        )}
                    </div>
                    <p>{t('front.title', { title: one.title })}</p>
                    <Quiet>{t(`front.${one.id}`)}</Quiet>
                    <Quiet>{t(`front.${one.state}`, { title: one.title })}</Quiet>
                </li>
            ))}
        </ul>
    );
}
