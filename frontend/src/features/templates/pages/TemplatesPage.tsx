import {
    useEffect,
    useRef,
    useState,
} from 'react';

import { useNavigate } from 'react-router-dom';

import { useAuthStore } from '../../auth/authStore';

import {
    archiveTemplate,
    createTemplate,
    createTemplateVersion,
    getTemplate,
    getTemplateHistory,
    getTemplateShares,
    getTemplates,
    installTemplate,
    revokeTemplateShare,
    shareTemplate,
    unlistTemplate,
} from '../../../api/templateApi';

import { askUser } from '../../../utils/dialog';

import { errorMessage } from '../../../utils/errorMessage';

import { uuid } from '../../../utils/network';

import Pagination from '../../../components/Pagination';

import OrganizationId from '../components/OrganizationId';

import TemplateCard from '../components/TemplateCard';

import WorkflowPortabilityPanel
    from '../components/WorkflowPortabilityPanel';

import WorkflowSelect from '../components/WorkflowSelect';

import type {
    TemplateCategory,
    TemplateDetail,
    TemplateMetadata,
    TemplateScope,
    TemplateShare,
    WorkflowTemplate,
} from '../types';

const categories: TemplateCategory[] = [
    'productivity',
    'marketing',
    'support',
    'data',
    'development',
    'other',
];

interface ContentProps {
    organizationId: string;
    organizationName: string;
    permissions: string[];
}

function TemplatesContent({
                              organizationId,
                              organizationName,
                              permissions,
                          }: ContentProps) {
    const navigate = useNavigate();

    const canInstall =
        permissions.includes('workflows.create');

    const canCreate =
        canInstall &&
        permissions.includes('workflows.update');

    const canUpdate =
        permissions.includes('workflows.update');

    const canShare =
        permissions.includes('workflows.delete');

    const [scope, setScope] =
        useState<TemplateScope>('marketplace');

    const [search, setSearch] = useState('');

    const [category, setCategory] =
        useState<TemplateCategory | ''>('');

    const [page, setPage] = useState(1);

    const [lastPage, setLastPage] = useState(1);

    const [items, setItems] =
        useState<WorkflowTemplate[]>([]);

    const [selected, setSelected] =
        useState<TemplateDetail | null>(null);

    const [history, setHistory] =
        useState<Array<{
            id: string;
            version: number;
            name: string;
        }>>([]);

    const [shares, setShares] =
        useState<TemplateShare[]>([]);

    const [recipient, setRecipient] =
        useState('');

    const [historyPage, setHistoryPage] = useState(1);

    const [historyLastPage, setHistoryLastPage] =
        useState(1);

    const [sharePage, setSharePage] = useState(1);

    const [shareLastPage, setShareLastPage] =
        useState(1);

    const [formMode, setFormMode] =
        useState<'create' | 'version' | null>(null);

    const [metadata, setMetadata] =
        useState<TemplateMetadata>({
            workflow_id: '',
            name: '',
            description: '',
            category: 'productivity',
            confirmed: false,
        });

    // The list that was asked for, and the one that has arrived.
    const [loaded, setLoaded] = useState('');

    const [busy, setBusy] = useState(false);

    const [error, setError] =
        useState<string | null>(null);

    const [refreshKey, setRefreshKey] =
        useState(0);

    const requested = JSON.stringify([
        scope, search, category, page, refreshKey,
    ]);

    const loading = loaded !== requested;

    const [installName, setInstallName] = useState('');

    const busyRef = useRef(false);

    const detailRequest = useRef(0);

    const mounted = useRef(true);

    const errorRef = useRef<HTMLParagraphElement>(null);

    // The forms are far below the message.
    useEffect(() => {
        if (error) {
            errorRef.current?.scrollIntoView?.({ block: 'center' });
        }
    }, [error]);

    const installKeys =
        useRef<Record<string, string>>({});

    useEffect(() => {
        mounted.current = true;

        return () => {
            mounted.current = false;

            detailRequest.current += 1;
        };
    }, []);

    useEffect(() => {
        let active = true;

        const timer = window.setTimeout(async () => {
            try {
                const response = await getTemplates(
                    organizationId,

                    scope,

                    search,

                    category || undefined,

                    page,
                );

                if (active) {
                    setItems(response.data);

                    setLastPage(response.last_page);

                    setLoaded(requested);
                }
            } catch {
                if (active) {
                    setItems([]);

                    setError('Unable to load templates.');

                    setLoaded(requested);
                }
            }
        }, 250);

        return () => {
            active = false;

            window.clearTimeout(timer);
        };
    }, [
        organizationId,
        scope,
        search,
        category,
        page,
        requested,
    ]);

    useEffect(() => {
        if (!selected || scope !== 'library') {
            return;
        }

        let active = true;

        Promise.all([
            getTemplateHistory(
                organizationId,
                selected.template_id,
                historyPage,
            ),

            canShare
                ? getTemplateShares(
                    organizationId,
                    selected.template_id,
                    sharePage,
                )
                : Promise.resolve({
                    data: [],
                    last_page: 1,
                }),
        ])
            .then(([versions, grants]) => {
                if (active) {
                    setHistory(versions.data);

                    setHistoryLastPage(
                        versions.last_page,
                    );

                    setShares(grants.data);

                    setShareLastPage(
                        grants.last_page,
                    );
                }
            })
            .catch(() => {
                if (active) {
                    setHistory([]);
                    setShares([]);

                    setError(
                        'Unable to load template history or shares.',
                    );
                }
            });

        return () => {
            active = false;
        };
    }, [
        organizationId,
        scope,
        selected,
        canShare,
        historyPage,
        sharePage,
        refreshKey,
    ]);

    async function openTemplate(
        templateId: string,
        versionId: string,
        resetPages = true,
    ) {
        const requestId = ++detailRequest.current;

        setError(null);

        try {
            const detail = await getTemplate(
                organizationId,
                templateId,
                versionId,
            );

            if (
                mounted.current &&
                requestId === detailRequest.current
            ) {
                setSelected(detail);
                setInstallName(detail.name);

                if (resetPages) {
                    setHistoryPage(1);
                    setSharePage(1);
                }
            }
        } catch {
            if (
                mounted.current &&
                requestId === detailRequest.current
            ) {
                setSelected(null);

                setError(
                    'Template is no longer available.',
                );
            }
        }
    }

    async function operation(
        callback: () => Promise<void>,
    ) {
        if (busyRef.current) {
            return;
        }

        busyRef.current = true;

        setBusy(true);
        setError(null);

        try {
            await callback();
        } catch (failure) {
            if (mounted.current) {
                setError(
                    errorMessage(
                        failure,
                        'Operation failed. Refresh and check your permissions.',
                    ),
                );
            }
        } finally {
            busyRef.current = false;

            if (mounted.current) {
                setBusy(false);
            }
        }
    }

    function workflowCreated(id: string) {
        if (mounted.current) {
            navigate(`/workflows/${id}/edit`);
        }
    }

    function install() {
        const record = selected;

        const name = installName.trim();

        if (!record || !canInstall || !name) {
            return;
        }

        void operation(async () => {
            const key =
                `${record.version_id}:${name}`;

            installKeys.current[key] ??=
                uuid();

            const result = await installTemplate(
                organizationId,

                record.template_id,

                record.version_id,

                name,

                installKeys.current[key],
            );

            delete installKeys.current[key];

            workflowCreated(result.workflow_id);
        });
    }

    function saveTemplate() {
        const record = selected;

        if (
            !metadata.confirmed ||
            !metadata.name.trim() ||
            !metadata.workflow_id
        ) {
            return;
        }

        void operation(async () => {
            let result: TemplateDetail;

            if (formMode === 'version' && record) {
                const latest = items.find(
                    (item) =>
                        item.template_id === record.template_id,
                );

                if (!latest) {
                    throw new Error(
                        'Refresh the library before creating a version.',
                    );
                }

                result = await createTemplateVersion(
                    organizationId,

                    record.template_id,

                    latest.version,

                    metadata,
                );
            } else {
                result = await createTemplate(
                    organizationId,
                    metadata,
                );
            }

            if (!mounted.current) {
                return;
            }

            setSelected(result);
            setInstallName(result.name);

            setScope('library');

            setPage(1);

            setFormMode(null);

            setRefreshKey((value) => value + 1);
        });
    }

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-6">
            <header className="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 className="text-3xl font-bold">
                        Workflow Marketplace
                    </h1>

                    <p className="mt-1 text-gray-600">
                        Discover, reuse and share workflow templates.
                    </p>
                </div>

                {canCreate && (
                    <button
                        onClick={() => {
                            setFormMode('create');

                            setMetadata({
                                workflow_id: '',
                                name: '',
                                description: '',
                                category: 'productivity',
                                confirmed: false,
                            });
                        }}
                        className="rounded-lg bg-brand-blue px-4 py-2 text-sm font-medium text-white hover:bg-brand-blue-dark"
                    >
                        Create template
                    </button>
                )}
            </header>

            {error && (
                <p
                    ref={errorRef}
                    role="alert"
                    className="rounded-lg bg-brand-red-light p-4 text-brand-red-dark"
                >
                    {error}
                </p>
            )}

            <div className="flex gap-2 border-b border-slate-200">
                {(
                    [
                        ['marketplace', 'Marketplace'],
                        ['library', 'My library'],
                        ['shared', 'Shared with me'],
                    ] as const
                ).map(([value, label]) => (
                    <button
                        key={value}
                        onClick={() => {
                            detailRequest.current += 1;

                            setScope(value);

                            setSelected(null);

                            setFormMode(null);

                            setPage(1);
                        }}
                        className={`border-b-2 px-4 py-3 text-sm ${
                            scope === value
                                ? 'border-brand-blue font-medium text-brand-blue'
                                : 'border-transparent text-gray-600'
                        }`}
                    >
                        {label}
                    </button>
                ))}
            </div>

            {scope === 'shared' && (
                <OrganizationId
                    id={organizationId}
                    name={organizationName}
                />
            )}

            <div className="flex flex-wrap gap-3">
                <input
                    value={search}
                    onChange={(event) => {
                        setSearch(event.target.value);
                        setPage(1);
                    }}
                    placeholder="Search templates..."
                    className="min-w-60 flex-1 rounded-lg border border-slate-300 bg-white p-3"
                />

                <select
                    value={category}
                    onChange={(event) => {
                        setCategory(
                            event.target.value as
                                TemplateCategory | '',
                        );

                        setPage(1);
                    }}
                    className="rounded-lg border border-slate-300 bg-white p-3"
                >
                    <option value="">All categories</option>

                    {categories.map((item) => (
                        <option key={item} value={item}>
                            {item}
                        </option>
                    ))}
                </select>
            </div>

            {loading ? (
                <p>Loading templates...</p>
            ) : items.length === 0 ? (
                <p className="rounded-xl border border-slate-200 p-8 text-center text-gray-600">
                    No templates found.
                </p>
            ) : (
                <div className="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
                    {items.map((item) => (
                        <TemplateCard
                            key={item.version_id}
                            template={item}
                            onSelect={(template) => {
                                void openTemplate(
                                    template.template_id,

                                    template.version_id,
                                );
                            }}
                        />
                    ))}
                </div>
            )}

            {!loading && (
                <Pagination
                    page={page}
                    lastPage={lastPage}
                    onChange={setPage}
                />
            )}

            {selected && (
                <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-6">
                    <div className="flex items-center justify-between">
                        <h2 className="text-xl font-semibold">
                            {selected.name} · v{selected.version}
                        </h2>

                        <button
                            onClick={() => {
                                detailRequest.current += 1;

                                setSelected(null);
                            }}
                        >
                            Close
                        </button>
                    </div>

                    <p className="text-gray-600">
                        {selected.description}
                    </p>

                    <p className="text-sm">
                        {selected.definition.nodes.length} nodes ·{' '}
                        {selected.definition.edges.length} edges
                    </p>

                    <details>
                        <summary className="cursor-pointer text-brand-blue">
                            Review workflow definition
                        </summary>

                        <pre className="mt-3 max-h-80 overflow-auto rounded-lg bg-slate-950 p-4 text-xs text-white">
              {JSON.stringify(
                  selected.definition,
                  null,
                  2,
              )}
            </pre>
                    </details>

                    {canInstall && (
                        <div className="flex flex-wrap items-end gap-3">
                            <label className="block min-w-60 flex-1 text-sm">
                                Name of the new workflow

                                <input
                                    value={installName}
                                    maxLength={150}
                                    onChange={(event) =>
                                        setInstallName(event.target.value)
                                    }
                                    className="mt-1 w-full rounded-lg border border-slate-200 p-2"
                                />
                            </label>

                            <button
                                onClick={install}
                                disabled={busy || !installName.trim()}
                                className="rounded-lg bg-brand-blue px-4 py-2 text-sm font-medium text-white hover:bg-brand-blue-dark disabled:opacity-50"
                            >
                                Install template
                            </button>
                        </div>
                    )}

                    {scope === 'library' && (
                        <div className="space-y-4 border-t border-slate-200 pt-4">
                            <h3 className="font-semibold">
                                Version history
                            </h3>

                            <div className="flex flex-wrap gap-2">
                                {history.map((item) => (
                                    <button
                                        key={item.id}
                                        onClick={() =>
                                            void openTemplate(
                                                selected.template_id,

                                                item.id,

                                                false,
                                            )
                                        }
                                        className="rounded border border-slate-300 bg-white text-sm font-medium px-3 py-1"
                                    >
                                        v{item.version}
                                    </button>
                                ))}
                            </div>

                            <Pagination
                                page={historyPage}
                                lastPage={historyLastPage}
                                onChange={setHistoryPage}
                            />

                            {canUpdate && (
                                <button
                                    onClick={() => {
                                        setFormMode('version');

                                        setMetadata({
                                            workflow_id: '',

                                            name: selected.name,

                                            description:
                                                selected.description ?? '',

                                            category: selected.category,

                                            confirmed: false,
                                        });
                                    }}
                                    className="rounded border border-slate-300 bg-white text-sm font-medium px-4 py-2"
                                >
                                    Create new version
                                </button>
                            )}

                            {canShare && (
                                <div className="space-y-3 border-t border-slate-200 pt-4">
                                    <h3 className="font-semibold">
                                        Organization sharing
                                    </h3>

                                    <label className="block text-sm">
                                        Recipient's organization ID

                                        <input
                                            value={recipient}
                                            onChange={(event) =>
                                                setRecipient(event.target.value)
                                            }
                                            className="mt-1 w-full rounded-lg border border-slate-200 p-2"
                                        />

                                        <span className="mt-1 block text-xs text-gray-500">
                                            They can copy it under Templates →
                                            Shared with me.
                                        </span>
                                    </label>

                                    <button
                                        disabled={busy || !recipient.trim()}
                                        onClick={async () => {
                                            if (
                                                !(await askUser({
                                                    title: 'Share this template version?',
                                                    subject: selected.name,
                                                    text: `Organization ${recipient.trim()} will be able to copy exactly this version. Review its contents first.`,
                                                    action: 'Share version',
                                                }))
                                            ) {
                                                return;
                                            }

                                            void operation(async () => {
                                                await shareTemplate(
                                                    organizationId,

                                                    selected.template_id,

                                                    selected.version_id,

                                                    recipient.trim(),
                                                );

                                                if (mounted.current) {
                                                    setRecipient('');

                                                    setRefreshKey(
                                                        (value) => value + 1,
                                                    );
                                                }
                                            });
                                        }}
                                        className="rounded border border-slate-300 bg-white text-sm font-medium px-4 py-2"
                                    >
                                        Share selected version
                                    </button>

                                    {shares.map((grant) => (
                                        <div
                                            key={grant.recipient_organization_id}
                                            className="flex flex-wrap items-center justify-between gap-3 rounded border border-slate-200 p-3"
                                        >
                      <span className="break-all text-sm">
                        {grant.recipient_organization_id}
                      </span>

                                            <button
                                                disabled={busy}
                                                onClick={() => {
                                                    void operation(async () => {
                                                        await revokeTemplateShare(
                                                            organizationId,

                                                            selected.template_id,

                                                            grant.recipient_organization_id,
                                                        );

                                                        setRefreshKey(
                                                            (value) => value + 1,
                                                        );
                                                    });
                                                }}
                                                className="text-sm text-brand-red-dark"
                                            >
                                                Revoke
                                            </button>
                                        </div>
                                    ))}

                                    <Pagination
                                        page={sharePage}
                                        lastPage={shareLastPage}
                                        onChange={setSharePage}
                                    />

                                    <div className="flex flex-wrap gap-3">
                                        <button
                                            disabled={busy}
                                            onClick={() =>
                                                void operation(async () => {
                                                    await unlistTemplate(
                                                        organizationId,

                                                        selected.template_id,
                                                    );

                                                    setRefreshKey(
                                                        (value) => value + 1,
                                                    );
                                                })
                                            }
                                            className="rounded border border-slate-300 bg-white text-sm font-medium px-4 py-2"
                                        >
                                            Remove from marketplace
                                        </button>

                                        <button
                                            disabled={busy}
                                            onClick={async () => {
                                                if (
                                                    await askUser({
                                                        title: 'Archive this template?',
                                                        subject: selected.name,
                                                        text: 'It is removed from the marketplace, and organizations you shared it with lose access to it.',
                                                        action: 'Archive template',
                                                        tone: 'danger',
                                                    })
                                                ) {
                                                    void operation(async () => {
                                                        await archiveTemplate(
                                                            organizationId,

                                                            selected.template_id,
                                                        );

                                                        if (mounted.current) {
                                                            setSelected(null);

                                                            setRefreshKey(
                                                                (value) => value + 1,
                                                            );
                                                        }
                                                    });
                                                }
                                            }}
                                            className="rounded border border-slate-300 bg-white text-sm font-medium px-4 py-2 text-brand-red-dark"
                                        >
                                            Archive template
                                        </button>
                                    </div>
                                </div>
                            )}
                        </div>
                    )}
                </section>
            )}

            {formMode && (
                <section className="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
                    <h2 className="font-semibold">
                        {formMode === 'create'
                            ? 'Create template'
                            : 'Create template version'}
                    </h2>

                    <WorkflowSelect
                        key={formMode}
                        value={metadata.workflow_id}
                        onChange={(workflowId) =>
                            setMetadata({
                                ...metadata,

                                workflow_id: workflowId,

                                confirmed: false,
                            })
                        }
                    />

                    <label className="block text-sm">
                        Name

                        <input
                            value={metadata.name}
                            maxLength={150}
                            onChange={(event) =>
                                setMetadata({
                                    ...metadata,

                                    name: event.target.value,
                                })
                            }
                            className="mt-1 w-full rounded border border-slate-200 p-2"
                        />
                    </label>

                    <label className="block text-sm">
                        Description

                        <textarea
                            value={metadata.description}
                            maxLength={2000}
                            onChange={(event) =>
                                setMetadata({
                                    ...metadata,

                                    description: event.target.value,
                                })
                            }
                            className="mt-1 w-full rounded border border-slate-200 p-2"
                        />
                    </label>

                    <select
                        value={metadata.category}
                        onChange={(event) =>
                            setMetadata({
                                ...metadata,

                                category:
                                    event.target.value as TemplateCategory,
                            })
                        }
                        className="w-full rounded border border-slate-200 p-2"
                    >
                        {categories.map((item) => (
                            <option key={item} value={item}>
                                {item}
                            </option>
                        ))}
                    </select>

                    <label className="flex items-start gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={metadata.confirmed}
                            onChange={(event) =>
                                setMetadata({
                                    ...metadata,

                                    confirmed: event.target.checked,
                                })
                            }
                        />

                        I reviewed the source workflow for sensitive
                        data and understand external connections must
                        be configured again.
                    </label>

                    <div className="flex gap-3">
                        <button
                            disabled={
                                busy ||
                                !metadata.confirmed ||
                                !metadata.name.trim() ||
                                !metadata.workflow_id
                            }
                            onClick={saveTemplate}
                            className="rounded-lg bg-brand-blue px-4 py-2 text-sm font-medium text-white hover:bg-brand-blue-dark disabled:opacity-50"
                        >
                            Save template
                        </button>

                        <button
                            onClick={() => setFormMode(null)}
                            className="rounded-lg border border-slate-300 bg-white text-sm font-medium px-4 py-2"
                        >
                            Cancel
                        </button>
                    </div>
                </section>
            )}

            <WorkflowPortabilityPanel
                organizationId={organizationId}
                canImport={canInstall}
                canExport={false}
                onImported={workflowCreated}
            />
        </main>
    );
}

export default function TemplatesPage() {
    const user = useAuthStore(
        (state) => state.user,
    );

    const organizationId =
        user?.current_organization_id ??
        user?.organizations?.[0]?.id;

    const organization = user?.organizations?.find(
        (item) => item.id === organizationId,
    );

    const permissions =
        organization?.permissions ?? [];

    if (
        !organizationId ||
        !permissions.includes('workflows.view')
    ) {
        return <p>Template access is not available.</p>;
    }

    return (
        <TemplatesContent
            key={organizationId}
            organizationId={organizationId}
            organizationName={organization?.name ?? 'your organization'}
            permissions={permissions}
        />
    );
}