import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { api } from './api';
import { reachable } from '../utils/network';

export function createMonitoringEcho(
    organizationId: string
) {
    const driver = import.meta.env.VITE_BROADCAST_DRIVER;

    if (driver !== 'reverb' && driver !== 'pusher') {
        return null;
    }

    const reverb = driver === 'reverb';

    const key = reverb
        ? import.meta.env.VITE_REVERB_APP_KEY
        : import.meta.env.VITE_PUSHER_APP_KEY;

    if (!key) {
        return null;
    }

    const cluster = reverb
        ? 'mt1'
        : import.meta.env.VITE_PUSHER_APP_CLUSTER;

    const client = new Pusher(key, {
        cluster,

        forceTLS: reverb
            ? import.meta.env.VITE_REVERB_SCHEME !== 'http'
            : true,

        ...(reverb
            ? {
                wsHost: reachable(import.meta.env.VITE_REVERB_HOST),

                wsPort: Number(
                    import.meta.env.VITE_REVERB_PORT ?? 8080
                ),

                wssPort: Number(
                    import.meta.env.VITE_REVERB_PORT ?? 443
                ),

                enabledTransports: [
                    'ws',
                    'wss',
                ] as ('ws' | 'wss')[],
            }
            : {}),

        channelAuthorization: {
            transport: 'ajax',

            customHandler: (parameters, callback) => {
                api.post(
                    '/broadcasting/auth',
                    {
                        socket_id: parameters.socketId,
                        channel_name: parameters.channelName,
                    },
                    {
                        headers: {
                            'X-Organization-Id': organizationId,
                        },
                    }
                )
                    .then(response => {
                        callback(null, response.data);
                    })
                    .catch(() => {
                        callback(
                            new Error(
                                'Channel authorization failed.'
                            ),
                            null
                        );
                    });
            },
        },
    });

    const echo = new Echo({
        broadcaster: 'pusher',
        key,
        cluster,
        client,
    });

    return {
        echo,
        client,
    };
}