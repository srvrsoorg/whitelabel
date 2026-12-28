import GuestLayout from "@/pages/layouts/Guest.vue";
export default [
    {
        path: "/register",
        name: "register",
        component: () => import("@/pages/guest/Register.vue"),
        meta: {
            middleware: ["guest"], // Middleware for guest access
            title: "Register", // Title for the route
            layout: GuestLayout,
            setupReqiures: true,
        },
    },
    {
        path: "/login",
        name: "login",
        component: () => import("@/pages/guest/Login.vue"),
        meta: {
            middleware: ["guest"], // Middleware for guest access
            title: "Log In", // Title for the route
            layout: GuestLayout,
            setupReqiures: true,
        },
    },
    {
        path: "/two-factor-authentication",
        name: "Tfa",
        component: () => import("@/pages/guest/TfaVerify.vue"),
        meta: {
            middleware: ["guest"], // Middleware for guest access
            title: "Two Factor Authentication", // Title for the route
            layout: GuestLayout,
            setupReqiures: true,
        },
    },
    {
        path: "/forgot-password",
        name: "forgotPassword",
        component: () => import("@/pages/guest/ForgotPassword.vue"),
        meta: {
            middleware: ["guest"], // Middleware for guest access
            title: "Forgot your password?", // Title for the route
            layout: GuestLayout,
            setupReqiures: true,
        },
    },
    {
        path: "/reset-password/:token",
        name: "resetPassword",
        component: () => import("@/pages/guest/ResetPassword.vue"),
        meta: {
            middleware: ["guest"], // Middleware for guest access
            title: "Set New Password", // Title for the route
            layout: GuestLayout,
            setupReqiures: true,
        },
    },
    {
        path: "/setup",
        name: "setupPending",
        component: () => import("@/pages/SetupPending.vue"),
        meta: {
            title: "This panel is not ready yet", // Title for the route
            layout: GuestLayout,
            setupReqiures: false,
        },
    },
    {
        path: "/verify-transaction/:key",
        name: "verifyTransaction",
        component: () => import("@/pages/guest/TransactionVerify.vue"),
        meta: {
            title: "Checking your payment", // Title for the route
            setupReqiures: true,
        },
    },
    {
        path: "/:pathMatch(.*)*",
        name: "404",
        component: () => import("@/pages/PageNotFound.vue"),
        meta: {
            layout: GuestLayout,
            title: "Page Not Found",
        },
    },
    {
        path: "/verify/:key",
        name: "userVerification",
        component:()=>import('@/pages/guest/UserVerification.vue'),
        meta: {
            title: "Verifying your email address...",
        },
    },
];
