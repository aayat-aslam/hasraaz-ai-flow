import {
    useEffect,
    useState,
} from 'react';

import {
    Link,
    useNavigate,
    useParams,
} from 'react-router-dom';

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

            await integrationApi.finishOAuth(

                pending.organizationId,

                pending.provider,

                {

                    code: callback.code,

                    state: callback.state,

                    browser_proof:
                    pending.browser_proof,
                }
            );

            navigate(
                '/integrations',
                { replace: true }
            );

        } catch {

            setError(
                'Connection could not be completed. Start a new authorization.'
            );

        } finally {

            setSaving(false);
        }
    }

    return (

        <main className="mx-auto max-w-lg space-y-5 p-8">

            <h1 className="text-2xl font-semibold">
                Complete integration
            </h1>

            {valid && !error ? (

                <>

                    <p className="text-slate-600">
                        Confirm that you want to connect this application
                        to your current organization.
                    </p>

                    <button

                        className="rounded-lg bg-blue-600 px-5 py-2 text-white disabled:opacity-50"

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
                    className="rounded-lg bg-amber-50 p-4 text-amber-800"
                >

                    {error
                        || 'Authorization was denied, expired, or belongs to another session.'}

                </p>

            )}

            <div>

                <Link
                    to="/integrations"
                    className="text-sm text-blue-600"
                >
                    Return to integrations
                </Link>

            </div>

        </main>
    );
}