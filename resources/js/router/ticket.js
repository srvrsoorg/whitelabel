import userLayout from "@/pages/layouts/User.vue";
export default [
    {
        path: "/tickets",
        name: "tickets",
        component: () => import("@/pages/Tickets/Ticket.vue"),
        meta: {
            middleware: ["auth"],
            layout: userLayout,
            title: "Tickets",
            setupReqiures: true,
        },
    },
    {
        path: "/tickets/:id",
        name: "ticketshow",
        component: () => import("@/pages/Tickets/TicketShow.vue"),
        meta: {
            middleware: ["auth"],
            layout: userLayout,
            title: "Ticket",
            setupReqiures: true,
        },
    },
];
