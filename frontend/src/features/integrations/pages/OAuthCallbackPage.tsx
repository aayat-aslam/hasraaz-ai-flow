import {
    useEffect,
    useState,
} from 'react';

import {
    Link,
    useNavigate,
    useParams,
} from 'react-router-dom';

import { PRIMARY_BUTTON } from '../../../utils/depth';
import { errorMessage } from '../../../utils/errorMessage';

import {
    useAuthStore,
} from '../../auth/authStore';

import {
    integrationApi,
} from '../../../api/integrationApi';

import type {
    PendingOAuth,
} from '../types/integration';

function readPending(): PendingOAuth | null {

    try {

        const raw = sessionStorage.getItem(
            'hasraaz:connector-oauth'
        );

        return raw
            ? JSON.parse(raw) as PendingOAuth
            : null;

    } catch {

        return null;
    }
}

export default function OAuthCallbackPage() {

    const { provider } = useParams();

    const navigate = useNavigate();

    const user = useAuthStore(
        state => state.user
    );

    const organizationId =
        user?.current_organization_id
        ?? user?.organizations[0]?.id;

    const [callback] = useState(() => {

        const query = new URLSearchParams(
            window.location.search
        );

        return {

            code: query.get('code') ?? '',

            state: query.get('state') ?? '',

            // The company that was chosen in QuickBooks.
            realmId: query.get('realmId'),

            denied: query.has('error'),
        };
    });

    const [pending] = useState(readPending);

    const [saving, setSaving] = useState(false);

    const [error, setError] = useState('');

    useEffect(() => {

        // Remove authorization code and state from the URL.
        window.history.replaceState(

            window.history.state,

            '',

            window.location.pathname
        );

    }, []);

    const valid = Boolean(

        pending

        && callback.code

        && !callback.denied

        && pending.provider === provider

        && pending.organizationId === organizationId

        && pending.state === callback.state
    );

    async function finish() {

        if (!valid || !pending || saving) {

            return;
        }

        setSaving(true);

        setError('');

        // The backend also enforces one-time consumption.
        sessionStorage.removeItem(
            'hasraaz:connector-oauth'
        );

        try {

            const connection = await integrationApi.finishOAuth(

                pending.organizationId,

                pending.provider,

                {

                    code: callback.code,

                    state: callback.state,

                    browser_proof:
                    pending.browser_proof,

                    ...(callback.realmId && {
                        realm_id: callback.realmId,
                    }),
                }
            );

            navigate(
                '/integrations',
                {
                    replace: true,
                    state: {
                        notice: `"${connection.name}" was connected.`,
                    },
                }
            );

        } catch (error) {

            setError(errorMessage(
                error,
                'Connection could not be completed. Start a new authorization.'
            ));

        } finally {

            setSaving(false);
        }
    }

    return (

        <main className="mx-auto max-w-lg space-y-5 p-8">

            <h1 className="text-2xl font-bold">
                Complete integration
            </h1>

            {valid && !error ? (

                <>

                    <p className="text-gray-600">
                        Confirm that you want to connect this application
                        to your current organization.
                    </p>

                    <button

                        className={`rounded-lg bg-brand-blue px-5 py-2.5 text-sm font-medium text-white hover:bg-brand-blue-dark disabled:opacity-50 ${PRIMARY_BUTTON}`}

                        disabled={saving}

                        onClick={finish}

                    >

                        {saving
                            ? 'Completing connection...'
                            : 'Complete connection'}

                    </button>

                </>

            ) : (

                <p
                    role="alert"
                    className="rounded-lg bg-brand-red-light p-4 text-sm text-brand-red-dark"
                >

                    {error
                        || 'Authorization was denied, expired, or belongs to another session.'}

                </p>

            )}

            <div>

                <Link
                    to="/integrations"
                    className="text-sm font-medium text-brand-blue hover:text-brand-blue-dark"
                >
                    Return to integrations
                </Link>

            </div>

        </main>
    );
}