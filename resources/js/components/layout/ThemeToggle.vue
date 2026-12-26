<template>
  <Menu as="div" class="relative">
    <MenuButton class="btn-bar w-9" :aria-label="$t('Theme')">
      <Icon :name="theme.dark ? 'moon' : 'sun'" />
    </MenuButton>
    <MenuItems
      class="absolute right-0 z-50 mt-1.5 w-36 rounded-lg border border-line bg-popover p-1 shadow-float outline-none"
    >
      <MenuItem v-for="option in options" :key="option.value" v-slot="{ active }">
        <button
          type="button"
          :class="['menu-item', { 'bg-muted': active }]"
          @click="choose(option.value)"
        >
          <Icon :name="option.icon" class="text-muted-fg" />
          <span class="flex-1">{{ $label(option.label) }}</span>
          <Icon v-if="theme.choice === option.value" name="check" class="text-brand-text" />
        </button>
      </MenuItem>
    </MenuItems>
  </Menu>
</template>

<script>
import { Menu, MenuButton, MenuItem, MenuItems } from "@headlessui/vue";
import { useAuthStore } from "@/store/auth";
import { theme } from "@/theme";

export default {
  name: "ThemeToggle",
  components: { Menu, MenuButton, MenuItem, MenuItems },
  setup() {
    return {
      theme,
      options: [
        { value: "light", label: "Light", icon: "sun" },
        { value: "dark", label: "Dark", icon: "moon" },
        { value: "system", label: "System", icon: "system" },
      ],
    };
  },
  methods: {
    choose(choice) {
      useAuthStore().saveTheme(choice);
    },
  },
};
</script>
