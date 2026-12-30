import { createRouter, createWebHistory } from "vue-router";
import { useAuthStore } from "@/store/auth";
import { useSetupStore } from "@/store/setup";
import toast from "@/plugins/toast-notification";
import { label, language, t } from "@/language";
import { watch } from "vue";

import GuestRoutes from "@/router/guest";
import DashboardRoutes from "@/router/dashboard";
import AccountRoutes from "@/router/account";
import ServerRoutes from "@/router/server";
import AdminRoutes from "@/router/admin";
import BillingRoutes from "@/router/billing";
import TicketRoutes from '@/router/ticket'

const allowRegistration = import.meta.env.VITE_ALLOW_REGISTRATION !== 'false';

const routes = [
    ...GuestRoutes.filter(route =>
        allowRegistration || route.name !== 'register'
    ),
    ...DashboardRoutes,
    ...AccountRoutes,
    ...ServerRoutes,
    ...AdminRoutes,
    ...BillingRoutes,
    ...TicketRoutes,
];
const router = createRouter({
    history: createWebHistory(),
    routes,
});

function showTitle(route) {
    const title = (route.meta.title || "").split(" | ").map(label).join(" | ");
    document.title = `${title} - ${window.siteSettings?.app_name ?? "Whitelabel"}`;
}
watch(language, () => showTitle(router.currentRoute.value));

router.beforeEach(async (to, from, next) => {
    showTitle(to);

    const authStore = useAuthStore();
    const middleware = to.meta.middleware || [];
    const hasSetupProperty = to.meta.hasOwnProperty("setupReqiures");

    if (hasSetupProperty) {
        const answered = await useSetupStore().getSetupStatus();
        const setupComplete = answered
            ? useSetupStore().setupComplete
            : to.meta.setupReqiures;

        if (to.meta.setupReqiures && !setupComplete) {
            next({ name: "setupPending" });
        } else if (!to.meta.setupReqiures && setupComplete) {
            if (authStore.authenticated) {
                next({ name: "dashboard" });
            } else {
                next({ name: "login" });
            }
        } else if (to.meta.setupReqiures && setupComplete) {
            if (middleware && middleware.includes("guest")) {
                if (authStore.authenticated) {
                    next({ name: "dashboard" });
                } else {
                    next();
                }
            } else if (middleware && middleware.includes("auth")) {
                if (!authStore.authenticated) {
                    next({ name: "login" });
                } else {
                    authStore.getUser()
                    if (middleware.includes("admin") && !authStore.is_admin) {
                        toast.error(t("You are not authorized to access this page!"));
                        next({ name: "dashboard" });
                    } else {
                        next();
                    }
                }
            } else {
                next();
            }
        } else {
            next();
        }
    } else {
        next();
    }
});

export default router;
