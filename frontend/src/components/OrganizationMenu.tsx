import { useEffect, useRef, useState, type FormEvent } from "react";

import { Building2, Check, Plus } from "lucide-react";
import { useNavigate } from "react-router-dom";

import { useAuthStore } from "../features/auth/authStore";
import { PLAIN_BUTTON, PRIMARY_BUTTON } from "../utils/depth";
import { errorMessage } from "../utils/errorMessage";
import IconInput from "./IconInput";

/** Shows the current organization, switches it and creates new ones. */
export default function OrganizationMenu() {
    const user = useAuthStore((state) => state.user);
    const switchOrganization = useAuthStore(
        (state) => state.switchOrganization
    );
    const createOrganization = useAuthStore(
        (state) => state.createOrganization
    );
    const navigate = useNavigate();

    const [open, setOpen] = useState(false);
    const [creating, setCreating] = useState(false);
    const [name, setName] = useState("");
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState("");

    const menu = useRef<HTMLDivElement>(null);
    const button = useRef<HTMLButtonElement>(null);

    useEffect(() => {
        if (!open) return;

        const onPointerDown = (event: PointerEvent) => {
            if (!menu.current?.contains(event.target as Node)) setOpen(false);
        };

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key !== "Escape") return;

            setOpen(false);
            button.current?.focus();
        };

        document.addEventListener("pointerdown", onPointerDown);
        document.addEventListener("keydown", onKeyDown);

        return () => {
            document.removeEventListener("pointerdown", onPointerDown);
            document.removeEventListener("keydown", onKeyDown);
        };
    }, [open]);

    if (!user) return null;

    const currentId = user.current_organization_id ?? user.organizations[0]?.id;
    const current = user.organizations.find((item) => item.id === currentId);
    const label = `Organization: ${current?.name ?? "none"}`;

    function toggle() {
        setOpen(!open);
        setCreating(false);
        setName("");
        setError("");
    }

    async function change(action: () => Promise<void>, problem: string) {
        if (busy) return;

        setBusy(true);
        setError("");

        try {
            await action();
            setOpen(false);
            // The open page may belong to the organization before.
            navigate("/dashboard");
        } catch (error) {
            setError(errorMessage(error, problem));
        } finally {
            setBusy(false);
        }
    }

    function submit(event: FormEvent) {
        event.preventDefault();

        void change(
            () => createOrganization(name.trim()),
            "Unable to create the organization."
        );
    }

    return (
        <div ref={menu} className="sm:relative">
            <button
                ref={button}
                type="button"
                title={label}
                aria-label={label}
                aria-expanded={open}
                aria-controls="organization-menu"
                onClick={toggle}
                className={`flex items-center gap-2 rounded-lg border border-slate-300 bg-white p-2 text-sm font-medium text-slate-700 hover:bg-slate-100 sm:p-2.5 ${PLAIN_BUTTON}`}
            >
                <Building2
                    aria-hidden="true"
                    size={18}
                    className="shrink-0"
                />
                {/* The links need the room on medium sizes. */}
                <span className="hidden max-w-36 truncate sm:max-xl:inline min-[1800px]:inline">
                    {current?.name ?? "No organization"}
                </span>
            </button>

            {open && (
                <div
                    id="organization-menu"
                    className="absolute inset-x-4 top-full mt-3 rounded-xl border border-slate-200 bg-white p-2 text-sm shadow-xl sm:inset-x-auto sm:right-0 sm:mt-6 sm:w-80"
                >
                    {error && (
                        <p
                            role="alert"
                            className="mb-2 rounded-lg bg-brand-red-light p-3 text-brand-red-dark"
                        >
                            {error}
                        </p>
                    )}

                    {creating ? (
                        <form onSubmit={submit} className="space-y-4 p-2">
                            <IconInput
                                icon={Building2}
                                tone="green"
                                label="Organization name"
                                required
                                autoFocus
                                maxLength={255}
                                value={name}
                                onChange={(event) =>
                                    setName(event.target.value)
                                }
                            />

                            <p className="text-gray-600">
                                The free trial is only for the first
                                organization you own. Others need a paid plan
                                to run workflows.
                            </p>

                            <div className="flex justify-end gap-3 pb-1">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setCreating(false);
                                        setError("");
                                    }}
                                    className={`rounded-lg border border-slate-300 bg-white px-4 py-2 font-medium text-slate-700 hover:bg-slate-100 ${PLAIN_BUTTON}`}
                                >
                                    Back
                                </button>

                                <button
                                    disabled={busy || !name.trim()}
                                    className={`rounded-lg bg-brand-blue px-4 py-2 font-medium text-white hover:bg-brand-blue-dark disabled:opacity-50 ${PRIMARY_BUTTON}`}
                                >
                                    {busy ? "Creating..." : "Create"}
                                </button>
                            </div>
                        </form>
                    ) : (
                        <>
                            <h2 className="px-3 py-2 font-semibold">
                                Your organizations
                            </h2>

                            <ul className="max-h-72 overflow-y-auto">
                                {user.organizations.map((item) => (
                                    <li key={item.id}>
                                        <button
                                            type="button"
                                            disabled={busy}
                                            aria-current={
                                                item.id === currentId ||
                                                undefined
                                            }
                                            onClick={() =>
                                                item.id === currentId
                                                    ? setOpen(false)
                                                    : void change(
                                                          () =>
                                                              switchOrganization(
                                                                  item.id
                                                              ),
                                                          "Unable to switch the organization."
                                                      )
                                            }
                                            className="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left hover:bg-brand-blue/10 disabled:opacity-50 dark:hover:bg-brand-blue/40"
                                        >
                                            <span className="min-w-0 flex-1">
                                                <span className="block truncate font-medium">
                                                    {item.name}
                                                </span>
                                                <span className="block text-gray-600 capitalize">
                                                    {item.role}
                                                </span>
                                            </span>

                                            {item.id === currentId && (
                                                <Check
                                                    aria-hidden="true"
                                                    size={18}
                                                    className="shrink-0 text-brand-blue"
                                                />
                                            )}
                                        </button>
                                    </li>
                                ))}
                            </ul>

                            <button
                                type="button"
                                onClick={() => {
                                    setCreating(true);
                                    setError("");
                                }}
                                className="mt-2 flex w-full items-center gap-2 rounded-lg border-t border-slate-200 px-3 py-2.5 font-medium text-brand-blue hover:bg-brand-blue/10 dark:hover:bg-brand-blue/40"
                            >
                                <Plus aria-hidden="true" size={18} />
                                Create organization
                            </button>
                        </>
                    )}
                </div>
            )}
        </div>
    );
}
