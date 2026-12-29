import axios from "axios";

import { reachable } from "../utils/network";

export const api = axios.create({
    baseURL: reachable(import.meta.env.VITE_API_BASE_URL),
    headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
    },
});

// Attach the current access token.
api.interceptors.request.use((config) => {
    const token = localStorage.getItem("access_token");

    if (token) {
        config.headers.Authorization = `Bearer ${token}`;
    }

    const organizationId = localStorage.getItem(
        "current_organization_id"
    );

    // A request may name its own organization, as the workflow builder does.
    if (
        organizationId &&
        !config.headers.has("X-Organization-Id")
    ) {
        config.headers.set("X-Organization-Id", organizationId);
    }

    return config;
});

let refreshPromise: Promise<string> | null = null;

api.interceptors.response.use(
    (response) => response,

    async (error) => {
        const originalRequest = error.config;

        if (
            error.response?.status === 401 &&
            originalRequest &&
            !originalRequest._retry &&
            !originalRequest.url?.includes("/auth/login") &&
            !originalRequest.url?.includes("/auth/register") &&
            !originalRequest.url?.includes("/auth/refresh")
        ) {
            originalRequest._retry = true;

            try {
                if (!refreshPromise) {
                    refreshPromise = api
                        .post("/auth/refresh")
                        .then((response) => {
                            const newToken = response.data.access_token;

                            localStorage.setItem("access_token", newToken);

                            return newToken;
                        })
                        .finally(() => {
                            refreshPromise = null;
                        });
                }

                const token = await refreshPromise;

                originalRequest.headers.Authorization =
                    `Bearer ${token}`;

                return api(originalRequest);

            } catch (refreshError) {
                // Keep the session if the refresh failed for another reason,
                // such as the API being unreachable.
                if (
                    axios.isAxiosError(refreshError) &&
                    refreshError.response?.status === 401
                ) {
                    localStorage.removeItem("access_token");
                    localStorage.removeItem("current_organization_id");

                    window.location.assign("/login");
                }

                return Promise.reject(refreshError);
            }
        }

        return Promise.reject(error);
    }
);
