import toast from "@/plugins/toast-notification";

const KEY = "message_after_reload";

// The name, logo, color and currency are part of the page itself, so they only change with a reload.
// A message shown before it would be gone at once, so it waits until the page is back.
export function reloadWithMessage(message, type = "success") {
    sessionStorage.setItem(KEY, JSON.stringify({ message, type }));
    location.reload();
}

// After an update of the panel, a tab reloads by itself when it opens the next page. That is
// often right after saving, so a message that is still on the screen comes along.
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
