import toast from "@/plugins/toast-notification";

const KEY = "message_after_reload";

// The name, logo, color and currency only change with a reload, so the message waits for it.
export function reloadWithMessage(message, type = "success") {
    sessionStorage.setItem(KEY, JSON.stringify({ message, type }));
    location.reload();
}

// Keeps the message on the screen when a tab reloads after an update of the panel.
let last = null;
export function rememberMessage(shown) {
    last = { message: shown.content, type: shown.type, until: Date.now() + (shown.timeout || 5000) };
    return shown;
}

export function reloadWithLastMessage() {
    if (last?.until > Date.now()) reloadWithMessage(last.message, last.type);
    else location.reload();
}

export function showMessageAfterReload() {
    const waiting = sessionStorage.getItem(KEY);
    if (!waiting) return;
    sessionStorage.removeItem(KEY);
    const { message, type } = JSON.parse(waiting);
    toast[type](message);
}
