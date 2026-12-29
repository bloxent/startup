import { useCurrentServer } from '@pterodactyl/sdk';
import { Dot, Go } from './parts';
import { useOpen, useSaid } from './plans';
import { useWords } from './words';

export interface Said {
    /** How many things keep the command from starting. */
    bad: number;
    /** A trial that runs, or one that ended with the old command within the last hour. */
    trial: 'runs' | 'back' | null;
}

const To = ({ children, isSecondary }: { children: string; isSecondary?: boolean }) => (
    <Go isSecondary={isSecondary} destination={{ extension: 'startup', screen: 'main', params: { id: location.pathname.split('/')[2] ?? '' } }}>
        {children}
    </Go>
);

/** On the panel's own page about the start: the way to the pieces. */
export function Beside() {
    const { t, dir, silent } = useWords();
    const uuid = useCurrentServer()?.attributes.uuid;
    const open = useOpen('startup', uuid);
    const said = useSaid<Said>('startup', uuid);
    if (silent || !open || !said) return null;
    return (
        <div dir={dir} className='startupx-near' data-outer>
            <div className='startupx-box startupx-line'>
                <p>{t('near.startup')}</p>
                <To isSecondary>{t('near.open')}</To>
            </div>
        </div>
    );
}

/** Above the console: only when the start would fail, or a trial says something. */
export function Before() {
    const { t, dir, silent } = useWords();
    const uuid = useCurrentServer()?.attributes.uuid;
    const open = useOpen('startup', uuid);
    const said = useSaid<Said>('startup', uuid);
    if (silent || !open || !said || (!said.trial && said.bad === 0)) return null;
    return (
        <div dir={dir} className='startupx-near'>
            <div className='startupx-box startupx-line'>
                <p>
                    <Dot tone={said.trial === 'runs' ? 'wait' : 'bad'} /> {said.trial ? t(`near.${said.trial}`) : t('near.bad', { count: said.bad })}
                </p>
                <To isSecondary>{t('near.open')}</To>
            </div>
        </div>
    );
}
