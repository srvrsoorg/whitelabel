// When the login has expired, every request of the page gets the same answer and shows it.
// One message is enough.
let loginMessage = null;

export function rememberLoginMessage(message) {
    loginMessage = message;
}

export function isRepeatedLoginMessage(message, onScreen) {
    return message.content === loginMessage && onScreen.some(({ content }) => content === loginMessage);
}
