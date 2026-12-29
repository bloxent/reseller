import './styles.css';
import { definePterodactylExtension, useCurrentUser } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { roleQuery } from './api';
import { News } from './Near';
import { named } from './named';

/** Who somebody is here: a seller, a customer of one, or neither. */
function useRole(): string | null | undefined {
    const user = useCurrentUser();
    return useQuery({ ...roleQuery, enabled: !!user }).data?.role;
}

export default definePterodactylExtension({
    setup({ screens, slots }) {
        screens.register('seller', named(() => import('./Seller')), {
            visible: function useVisible() {
                return useRole() === 'seller';
            },
        });
        screens.register('help', named(() => import('./Help')), {
            visible: function useVisible() {
                return useRole() === 'customer';
            },
        });
        screens.register('admin', named(() => import('./Admin')));
        slots.register('dashboard.before', News);
    },
});
