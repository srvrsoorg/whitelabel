import userLayout from "@/pages/layouts/User.vue";
export default [
    {
        name: "wallet",
        path: "/billing/wallet",
        component: () => import("@/pages/billings/Wallet.vue"),
        meta: {
            middleware: ["auth"],
            title: `Wallet | Billing`, // Title for the route
            layout: userLayout,
            setupReqiures: true,
        },
    },
    {
        name: "customerUsage",
        path: "/billing/usage-summary",
        component: () => import("@/pages/billings/UsageSummary.vue"),
        meta: {
            middleware: ["auth"],
            title: `Usage Summary | Billing`,
            layout: userLayout,
            setupReqiures: true,
        },
    },
    {
        name: "checkout",
        path: "/billing/checkout",
        component: () => import("@/pages/billings/Checkout.vue"),
        meta: {
            middleware: ["auth"],
            title: `Checkout | Billing`, // Title for the route
            layout: userLayout,
            setupReqiures: true,
        },
    },
    {
        name: "transactions",
        path: "/billing/transactions",
        component: () => import("@/pages/billings/Transactions.vue"),
        meta: {
            middleware: ["auth"],
            title: `Transactions | Billing`, // Title for the route
            layout: userLayout,
            setupReqiures: true,
        },
    },
    {
        name: "settings",
        path: "/billing/settings",
        component: () => import("@/pages/billings/Settings.vue"),
        meta: {
            middleware: ["auth"],
            title: `Settings | Billing`, // Title for the route
            layout: userLayout,
            setupReqiures: true,
        },
    },
    {
        name: "autoRecharge",
        path: "/billing/auto-recharge",
        component: () => import("@/pages/billings/AutoRecharge.vue"),
        meta: {
            middleware: ["auth"],
            title: `Auto Recharge | Billing`,
            layout: userLayout,
            setupReqiures: true,
        },
    },
    {
        name: "viewTransaction",
        path: "/billing/transactions/:key",
        component: () => import("@/pages/billings/ViewTransaction.vue"),
        meta: {
            middleware: ["auth"],
            title: `Transaction`, // Title for the route
            layout: userLayout,
            setupReqiures: true,
        },
    },
    {
        path: "/billing/details",
        redirect: { name: "settings" },
    },
];
