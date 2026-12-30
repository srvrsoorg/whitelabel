<template>
  <!-- The padding makes the icon easier to tap. -->
  <button
    type="button"
    v-tooltip="{ content: text, triggers, autoHide: true }"
    class="-m-2 inline-flex rounded-full p-2 text-muted-fg hover:text-foreground"
  >
    <Icon name="info" :size="14" />
  </button>
</template>

<script>
// The mouse event phones send after a tap would close the text again.
const triggers = window.matchMedia("(hover: hover)").matches ? ["hover", "focus", "click"] : ["click"];

export default {
  props: {
    text: { type: String, required: true },
  },
  data: () => ({ triggers }),
};
</script>
