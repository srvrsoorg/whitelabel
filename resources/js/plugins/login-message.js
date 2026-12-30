// An expired login makes every request fail with the same message. Show it once.
let loginMessage = null;

export function rememberLoginMessage(message) {
    loginMessage = message;
}

export function isRepeatedLoginMessage(message, onScreen) {
    return message.content === loginMessage && onScreen.some(({ content }) => content === loginMessage);
}
