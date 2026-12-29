import { Button, Input } from '@pterodactyl/sdk';
import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { send, why, type Name } from './api';
import { Ask, Field, Quiet } from './parts';
import { saved } from './step';
import { useWords } from './words';

/** A variable of the egg, changed by the panel's own address: its rules, its rights and its record count. */
export default function EggValue({ uuid, name, onClose, onDone }: { uuid: string; name: Name; onClose: () => void; onDone: () => void }) {
    const { t } = useWords();
    const client = useQueryClient();
    const [value, setValue] = useState(name.value ?? '');
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState<string>();
    const save = async () => {
        setBusy(true);
        try {
            await send('put', `/api/client/servers/${uuid}/startup/variable`, { key: name.name, value });
            saved();
            await client.invalidateQueries({ queryKey: ['startupx', uuid] });
            onDone();
            onClose();
        } catch (cause) {
            setTrouble(why(cause));
            setBusy(false);
        }
    };
    return (
        <Ask
            title={name.label || name.name}
            busy={busy}
            onClose={onClose}
            footer={
                <>
                    <Button isSecondary disabled={busy} onClick={onClose}>
                        {t('cancel')}
                    </Button>
                    <Button isLoading={busy} onClick={() => void save()}>
                        {t('save')}
                    </Button>
                </>
            }
        >
            <form
                className='startupx-stack'
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!busy) void save();
                }}
            >
                <Field label={name.name} error={trouble}>
                    {(id) => <Input id={id} dir='ltr' autoFocus autoComplete='off' value={value} onChange={(event) => setValue(event.currentTarget.value)} />}
                </Field>
                <Quiet>{t('egg_value')}</Quiet>
            </form>
        </Ask>
    );
}
