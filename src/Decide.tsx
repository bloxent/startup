import { Button } from '@pterodactyl/sdk';
import { useState } from 'react';
import { at, send, why, wordOf, type Whole } from './api';
import type { Draft } from './Page';
import { Ask, Between, Choices, Code, Dot, Quiet, Says, Wrong } from './parts';
import { saved } from './step';
import { useWords } from './words';

/** The last look before it counts: what changes, what is still wrong, and how it goes out. */
export default function Decide({ uuid, data, now, changes, onClose, onDone, onChanged }: { uuid: string; data: Whole; now: Draft; changes: { gone: string[]; come: string[] }; onClose: () => void; onDone: () => Promise<void>; onChanged: () => void }) {
    const { t } = useWords();
    const mayTry = data.can.trial && data.can.power;
    const [how, setHow] = useState<'trial' | 'save'>(mayTry ? 'trial' : 'save');
    const times = [...new Set([2, 5, 10, 20, data.minutes])].sort((a, b) => a - b);
    const [minutes, setMinutes] = useState(data.minutes);
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState<string | null>(null);
    const bad = now.seen.found.filter((one) => one.level === 'bad');
    const send_ = async () => {
        setBusy(true);
        setTrouble(null);
        try {
            const body = { seen: data.seen, pieces: now.raws, image: now.image === data.image ? null : now.image };
            await (how === 'trial' ? send('post', `${at(uuid)}/trial`, { ...body, minutes }) : send('put', at(uuid), body));
            saved();
            await onDone();
        } catch (cause) {
            setTrouble(why(cause));
            setBusy(false);
            // What the others did is brought here at once; the draft stays and stands on top of it.
            if (wordOf(cause) === 'changed') onChanged();
        }
    };
    const none = !mayTry && !data.can.save;
    return (
        <Ask
            title={t('decide')}
            wide
            kept
            busy={busy}
            onClose={onClose}
            footer={
                <>
                    <Button isSecondary disabled={busy} onClick={onClose}>
                        {t('cancel')}
                    </Button>
                    <Button isLoading={busy} disabled={none} onClick={() => void send_()}>
                        {t(how === 'trial' ? 'trial.start' : 'save')}
                    </Button>
                </>
            }
        >
            <Between short {...changes} />
            {now.image !== data.image && (
                <p>
                    {t('image')}: <Code>{data.images.find((one) => one.image === now.image)?.label ?? now.image}</Code>
                </p>
            )}
            {bad.length > 0 && (
                <div role='alert'>
                    <p>{t('still_bad')}</p>
                    <ul className='startupx-found'>
                        {bad.map((one, place) => (
                            <li key={place}>
                                <span>
                                    <Dot tone='bad' /> <Says>{one.text}</Says>
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            {mayTry && data.can.save && (
                <Choices
                    label={t('how')}
                    now={how}
                    onChange={setHow}
                    all={[
                        { id: 'trial', name: t('how_trial'), text: t('how_trial_text') },
                        { id: 'save', name: t('how_save'), text: t('how_save_text') },
                    ]}
                />
            )}
            {how === 'trial' && mayTry && <Choices label={t('minutes')} now={minutes} onChange={setMinutes} columns all={times.map((id) => ({ id, name: t('minutes_of', { count: id }) }))} />}
            {how === 'trial' && mayTry && !data.can.save && <Quiet>{t('how_trial_text')}</Quiet>}
            {!data.can.trial && data.can.save && <Quiet>{t('no_trial')}</Quiet>}
            {data.can.trial && !data.can.power && <Quiet>{t('no_power')}</Quiet>}
            {none && <Quiet>{t('none')}</Quiet>}
            <Wrong>{trouble}</Wrong>
        </Ask>
    );
}
