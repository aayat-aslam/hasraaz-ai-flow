import { useRef, useState, type ChangeEvent } from "react";

import { Building2, Camera, LogOut, Trash2, UserRound } from "lucide-react";

import { useAuthStore } from "../features/auth/authStore";
import { avatarUrl, squarePhoto } from "../utils/avatar";
import { PLAIN_BUTTON, TILE_SHADOW } from "../utils/depth";
import { errorMessage } from "../utils/errorMessage";
import { useDismiss } from "../utils/useDismiss";

/** The first letters of the first and the last name. */
function initials(name: string) {
    const words = name.trim().split(/\s+/);
    const used = words.length > 1 ? [words[0], words[words.length - 1]] : words;

    // Not word[0], which would cut some characters in half.
    return used.map((word) => [...word][0] ?? "").join("").toUpperCase();
}

interface AvatarProps {
    name: string;
    avatar?: string | null;
    className: string;
}

/** The photo, or the initials without one. */
function Avatar({ name, avatar, className }: AvatarProps) {
    const [broken, setBroken] = useState<string | null>(null);

    if (avatar && avatar !== broken) {
        return (
            <img
                src={avatarUrl(avatar)}
                alt=""
                onError={() => setBroken(avatar)}
                className={`shrink-0 rounded-full border-2 border-brand-blue object-cover ${className}`}
            />
        );
    }

    return (
        <span
            aria-hidden="true"
            className={`flex shrink-0 items-center justify-center rounded-full bg-brand-blue font-semibold text-[white] ${className}`}
            style={{ boxShadow: TILE_SHADOW }}
        >
            {initials(name) || <UserRound className="size-1/2" />}
        </span>
    );
}

/** Shows who is logged in, changes their photo and logs out. */
export default function ProfileMenu() {
    const user = useAuthStore((state) => state.user);
    const logout = useAuthStore((state) => state.logout);
    const setAvatar = useAuthStore((state) => state.setAvatar);

    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState("");

    const menu = useRef<HTMLDivElement>(null);
    const button = useRef<HTMLButtonElement>(null);
    const picker = useRef<HTMLInputElement>(null);

    useDismiss(open, setOpen, menu, button);

    if (!user) return null;

    const organizationId =
        user.current_organization_id ?? user.organizations[0]?.id;
    const organization = user.organizations.find(
        (item) => item.id === organizationId
    );

    async function save(photo: Blob | null, problem: string) {
        try {
            await setAvatar(photo);
        } catch (error) {
            setError(errorMessage(error, problem));
        }
    }

    async function choose(event: ChangeEvent<HTMLInputElement>) {
        const file = event.target.files?.[0];
        // Or choosing the same file again would do nothing.
        event.target.value = "";

        if (!file || busy) return;

        setBusy(true);
        setError("");

        const photo = await squarePhoto(file).catch(() => null);

        if (photo) {
            await save(photo, "Unable to save the photo.");
        } else {
            setError("This file can't be used. Choose a JPG, PNG or WebP photo.");
        }

        setBusy(false);
    }

    async function remove() {
        if (busy) return;

        setBusy(true);
        setError("");
        await save(null, "Unable to remove the photo.");
        setBusy(false);
    }

    return (
        <div ref={menu} className="sm:relative">
            <button
                ref={button}
                type="button"
                title="Profile"
                aria-label="Profile"
                aria-expanded={open}
                aria-controls="profile-menu"
                onClick={() => {
                    setOpen(!open);
                    setError("");
                }}
                className="flex rounded-full transition-transform motion-safe:hover:scale-105"
            >
                <Avatar
                    name={user.name}
                    avatar={user.avatar}
                    className="size-9 text-sm sm:size-10"
                />
            </button>

            {open && (
                <section
                    id="profile-menu"
                    aria-label="Profile"
                    className="surface absolute inset-x-4 top-full mt-3 rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-xl sm:inset-x-auto sm:right-0 sm:mt-6 sm:w-80"
                >
                    <div className="flex items-center gap-3">
                        <Avatar
                            name={user.name}
                            avatar={user.avatar}
                            className="size-14 text-xl"
                        />

                        <div className="min-w-0">
                            <p className="text-base font-semibold break-words">
                                {user.name}
                            </p>
                            <p className="text-gray-600 [overflow-wrap:anywhere]">
                                {user.email}
                            </p>
                        </div>
                    </div>

                    <input
                        ref={picker}
                        type="file"
                        aria-label="Photo"
                        accept="image/jpeg,image/png,image/webp"
                        onChange={(event) => void choose(event)}
                        className="hidden"
                    />

                    <div className="mt-4 flex gap-3">
                        <button
                            type="button"
                            disabled={busy}
                            onClick={() => picker.current?.click()}
                            className={`flex flex-1 items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white p-2 font-medium text-slate-700 hover:bg-slate-100 disabled:opacity-50 ${PLAIN_BUTTON}`}
                        >
                            <Camera aria-hidden="true" size={18} />
                            {busy
                                ? "Saving..."
                                : user.avatar
                                  ? "Change photo"
                                  : "Add photo"}
                        </button>

                        {user.avatar && (
                            <button
                                type="button"
                                title="Remove photo"
                                aria-label="Remove photo"
                                disabled={busy}
                                onClick={() => void remove()}
                                className={`rounded-lg border border-slate-300 bg-white p-2 text-brand-red-dark hover:bg-brand-red-light disabled:opacity-50 ${PLAIN_BUTTON}`}
                            >
                                <Trash2 aria-hidden="true" size={18} />
                            </button>
                        )}
                    </div>

                    {error && (
                        <p
                            role="alert"
                            className="mt-4 rounded-lg bg-brand-red-light p-3 text-brand-red-dark"
                        >
                            {error}
                        </p>
                    )}

                    {organization && (
                        <div className="mt-4 flex items-center gap-3 border-t border-slate-200 pt-4">
                            <Building2
                                aria-hidden="true"
                                size={18}
                                className="shrink-0 text-gray-600"
                            />

                            <div className="min-w-0">
                                <p className="font-medium break-words">
                                    {organization.name}
                                </p>
                                <p className="text-gray-600 capitalize">
                                    {organization.role}
                                </p>
                            </div>
                        </div>
                    )}

                    <div className="mt-4 border-t border-slate-200 pt-4 pb-1">
                        <button
                            type="button"
                            onClick={logout}
                            className={`flex w-full items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white p-2.5 font-medium text-slate-700 hover:bg-slate-100 ${PLAIN_BUTTON}`}
                        >
                            <LogOut aria-hidden="true" size={18} />
                            Logout
                        </button>
                    </div>
                </section>
            )}
        </div>
    );
}
