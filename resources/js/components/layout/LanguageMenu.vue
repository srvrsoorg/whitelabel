<template>
  <Menu as="div" class="relative">
    <MenuButton class="btn-bar gap-1.5 max-sm:w-9 sm:px-2.5" :aria-label="`${$t('Language')}: ${LANGUAGES[language]}`">
      <Icon name="language" />
      <span class="max-sm:hidden">{{ LANGUAGES[language] }}</span>
      <Icon name="chevron-down" :size="14" class="opacity-60 max-sm:hidden" />
    </MenuButton>
    <MenuItems
      class="absolute right-0 z-50 mt-1.5 w-44 rounded-lg border border-line bg-popover p-1 shadow-float outline-none"
    >
      <MenuItem v-for="(name, code) in LANGUAGES" :key="code" v-slot="{ active }">
        <button type="button" :lang="code" :class="['menu-item', { 'bg-muted': active }]" @click="choose(code)">
          <span class="flex-1">{{ name }}</span>
          <Icon v-if="language === code" name="check" class="text-brand-text" />
        </button>
      </MenuItem>
    </MenuItems>
  </Menu>
</template>

<script>
import { Menu, MenuButton, MenuItem, MenuItems } from "@headlessui/vue";
import { LANGUAGES, language } from "@/language";
import { useAuthStore } from "@/store/auth";

export default {
  name: "LanguageMenu",
  components: { Menu, MenuButton, MenuItem, MenuItems },
  setup() {
    return { LANGUAGES, language };
  },
  methods: {
    choose(code) {
      useAuthStore().saveLanguage(code);
    },
  },
};
</script>
