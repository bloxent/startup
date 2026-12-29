import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import { named } from './named';
import { Before, Beside } from './Near';
import { useOpen } from './plans';

export default definePterodactylExtension({
    setup({ screens, slots }) {
        screens.register('main', named(() => import('./Page')), {
            visible: function useVisible({ server }) {
                return useOpen('startup', server);
            },
        });
        screens.register('admin', named(() => import('./Admin')));
        slots.register('server.startup.before', Beside);
        slots.register('server.console.before', Before);
    },
});
