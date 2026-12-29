import { Button, toast } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useEffect, useRef, useState } from 'react';
import { at, get, send, why, type Trial } from './api';
import { Code, Dot, pieces, Quiet } from './parts';
import { useNow } from './ticking';
import { useWords } from './words';

const GONE = 'startupx-trial-seen';
const gone = () => {
    try {
        return Number(localStorage.getItem(GONE) ?? 0);
    } catch {
        return 0;
    }
};

/** A trial that runs, or how the last one ended. While it runs the page looks every three seconds; closed, the panel goes on by itself. */
export default function TrialCard({ uuid, trial, aside, mayStop, onOver, onAgain }: { uuid: string; aside: boolean; trial: Trial | null; mayStop: boolean; onOver: () => void; onAgain?: (raws: string[]) => void }) {
    const { t, left } = useWords();
    const runs = !!trial && trial.phase !== 'over';
    const { data } = useQuery({ queryKey: ['startupx', uuid, 'trial', trial?.id], enabled: runs, refetchInterval: 3000, queryFn: () => get<{ trial: Trial | null }>(`${at(uuid)}/trial`), retry: false });
    const now = data?.trial && trial && data.trial.id === trial.id ? data.trial : trial;
    const [busy, setBusy] = useState(false);
    const [seen, setSeen] = useState(gone);
    const clock = useNow(now?.now, runs);
    const over = now?.phase === 'over';
    const told = useRef(false);
    useEffect(() => {
        if (runs && over && !told.current) {
            told.current = true;
            onOver();
        }
        if (!over) told.current = false;
    }, [runs, over, onOver]);
    // Beside the other parts of the page only while it runs, or when it ended before one's eyes.
    if (!now || (over && (now.id <= seen || (aside && !told.current)))) return null;

    const stop = async () => {
        setBusy(true);
        try {
            await send('delete', `${at(uuid)}/trial`);
            onOver();
        } catch (cause) {
            toast.error(why(cause));
        }
        setBusy(false);
    };
    const hide = () => {
        setSeen(now.id);
        try {
            localStorage.setItem(GONE, String(now.id));
        } catch {
            // It comes again after a reload, no more than that.
        }
    };
    const end = now.began_at === null ? null : now.began_at + now.minutes * 60;
    const part = now.began_at === null || end === null ? 0 : Math.min(1, Math.max(0, (clock - now.began_at) / (end - now.began_at)));
    return (
        <section className='startupx-box startupx-trial' aria-live='polite'>
            <div className='startupx-line'>
                <h2>
                    <Dot tone={!over ? 'wait' : now.result === 'good' ? 'good' : now.result === 'back' ? 'bad' : 'quiet'} /> {t(!over ? `trial.${now.phase}` : now.result === 'back' ? 'record.back' : `trial.${now.result}`)}
                </h2>
                {over ? (
                    <button type='button' className='startupx-link' onClick={hide}>
                        {t('close')}
                    </button>
                ) : (
                    mayStop &&
                    now.phase !== 'back' && (
                        <Button isSecondary isLoading={busy} onClick={() => void stop()}>
                            {t('trial.stop')}
                        </Button>
                    )
                )}
            </div>
            {!over && (
                <>
                    <div className='startupx-bar' role='progressbar' aria-label={t('trial.time')} aria-valuemin={0} aria-valuemax={100} aria-valuenow={Math.round(part * 100)} data-up={now.phase === 'up' || undefined}>
                        <span style={{ transform: `scaleX(${now.phase === 'up' ? 1 : part})` }} />
                    </div>
                    <Quiet>
                        {now.phase === 'begin' ? t(now.was_on ? 'trial.begin_on' : 'trial.begin_off') : now.phase === 'up' ? t('trial.up_text') : now.phase === 'back' ? t(now.was_on && now.why !== 'hand' ? 'trial.back_wait' : 'trial.back_now') : t('trial.left', { time: left((end ?? clock) - clock) })} {t('trial.closing')}
                    </Quiet>
                </>
            )}
            {over && now.result === 'good' && <p>{t('trial.good_text', { time: left(now.took ?? 0) })}</p>}
            {over && now.result === 'back' && (
                <>
                    <p>
                        {t(`why.${now.why}`)} {t(now.was_on ? 'trial.back_on' : 'trial.back_off')}
                    </p>
                    {now.said && <p className='startupx-strong'>{t(`said.${now.said}`)}</p>}
                    {now.command && <Code block>{now.command}</Code>}
                    {now.log && (
                        <details className='startupx-fold'>
                            <summary>{t('trial.log')}</summary>
                            <pre dir='ltr' tabIndex={0} className='startupx-code startupx-log'>
                                {pieces(now.log)}
                            </pre>
                        </details>
                    )}
                    {now.closed && <Quiet>{t('trial.closed')}</Quiet>}
                    {onAgain && now.raw && (
                        <Button isSecondary onClick={() => (onAgain(now.raw!), hide())}>
                            {t('trial.again')}
                        </Button>
                    )}
                </>
            )}
            {over && now.result && ['stopped', 'outside', 'state'].includes(now.result) && <p>{t(`trial.${now.result}_text`)}</p>}
        </section>
    );
}
