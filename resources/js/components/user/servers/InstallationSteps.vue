<template>
  <ol class="space-y-3">
    <li
      v-for="(step, index) in steps"
      :key="index"
      :aria-current="step.status === 'running' ? 'step' : null"
      class="flex min-w-0 items-center gap-2.5 text-sm"
    >
      <span :class="['flex h-5 w-5 flex-shrink-0 items-center justify-center rounded-full text-[11px] font-semibold', LOOK[step.status]?.dot ?? LOOK.waiting.dot]">
        <Icon v-if="LOOK[step.status]?.icon" :name="LOOK[step.status].icon" :size="12" :class="{ 'animate-spin': step.status === 'running' }" />
        <template v-else>{{ index + 1 }}</template>
      </span>
      <!-- The API sends the titles in the language of the page. -->
      <span :class="['min-w-0', LOOK[step.status]?.text ?? LOOK.waiting.text]">{{ step.title }}</span>
    </li>
  </ol>
</template>

<script>
const LOOK = {
  done: { icon: "check", dot: "bg-success/10 text-success", text: "text-foreground" },
  running: { icon: "spinner", dot: "bg-brand/10 text-brand-text", text: "font-medium text-foreground" },
  failed: { icon: "close", dot: "bg-danger/10 text-danger", text: "font-medium text-danger" },
  waiting: { dot: "bg-muted text-muted-fg", text: "text-muted-fg" },
};

export default {
  name: "InstallationSteps",
  props: {
    steps: { type: Array, default: () => [] },
  },
  setup() {
    return { LOOK };
  },
};
</script>
