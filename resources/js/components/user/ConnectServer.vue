<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="mb-3"><BackLink :to="{ name: 'customerServers' }">{{ $t("Back to Servers") }}</BackLink></div>
  <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Create a Server") }}</h1>
  <div v-if="fetchingProviders" role="status" :aria-label="$t('Loading')" class="mt-5 grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_19rem]">
    <div class="panel divide-y divide-line">
      <div v-for="count in [5, 4, 3, 4]" :key="count" class="p-5">
        <Skeleton class="mb-3 w-28" />
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"><Skeleton v-for="n in count" :key="n" class="h-11" /></div>
      </div>
    </div>
    <div class="panel hidden space-y-4 p-5 xl:block"><Skeleton v-for="n in 6" :key="n" /><Skeleton class="h-9" /></div>
  </div>
  <template v-else-if="isSetUp">
    <p v-if="unverified" class="mt-5 rounded-lg border border-warning/25 bg-warning/5 px-4 py-2.5 text-sm">
      {{ $t("Please verify your email address to create a server.") }}
    </p>
    <div class="mt-5 grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_19rem]">
      <div class="panel divide-y divide-line">
        <section v-if="providerList.length > 1" class="p-5">
          <RadioGroup v-model="server.provider" :disabled="unverified">
            <RadioGroupLabel as="h2" :class="titleClass">{{ $t("Provider") }}</RadioGroupLabel>
            <div class="mt-3 grid grid-cols-2 gap-3 max-[359px]:grid-cols-1 md:grid-cols-3">
              <RadioGroupOption v-for="provider in providerList" :key="provider.id" v-slot="{ checked }" as="template" :value="provider.provider">
                <div :class="[tileClass, 'flex h-12 items-center gap-2.5 px-3', checked ? chosenClass : idleClass]">
                  <img :src="cloudLogos[provider.provider].logo" alt="" class="h-6 w-6 flex-shrink-0 object-contain" />
                  <span class="min-w-0 text-sm font-medium leading-tight">{{ cloudLogos[provider.provider].title }}</span>
                </div>
              </RadioGroupOption>
            </div>
          </RadioGroup>
          <small id="provider_message" class="error_message text-xs text-danger"></small>
        </section>

        <section class="p-5">
          <RadioGroup v-model="server.web_server">
            <RadioGroupLabel as="h2" :class="titleClass">{{ $t("Tech Stack") }}</RadioGroupLabel>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
              <RadioGroupOption v-for="service in services" :key="service.id" v-slot="{ checked }" as="template" :value="service.value">
                <div :class="[tileClass, 'flex items-start gap-3 p-3', checked ? chosenClass : idleClass]">
                  <img :src="service.img" alt="" class="-mt-0.5 h-6 w-6 flex-shrink-0 object-contain" />
                  <div class="min-w-0">
                    <p class="flex items-center gap-2 text-sm font-medium">{{ $label(service.title) }} <Badge v-if="service.beta" :badgeTitle="$t('BETA')" /></p>
                    <p class="mt-0.5 text-xs leading-relaxed text-muted-fg">{{ service.features.map((feature) => $label(feature)).join(" · ") }}</p>
                  </div>
                </div>
              </RadioGroupOption>
            </div>
          </RadioGroup>
          <small id="web_server_message" class="error_message text-xs text-danger"></small>
        </section>

        <section class="p-5">
          <RadioGroup v-model="server.version">
            <RadioGroupLabel as="h2" :class="titleClass">{{ $t("Operating System") }}</RadioGroupLabel>
            <div class="mt-3 grid grid-cols-3 gap-2 sm:gap-3">
              <RadioGroupOption v-for="version in offeredVersions" :key="version.value" v-slot="{ checked }" as="template" :value="version.value">
                <div :class="[tileClass, 'flex items-center gap-2.5 p-3 max-sm:flex-col max-sm:gap-1.5 max-sm:px-1 max-sm:text-center', checked ? chosenClass : idleClass]">
                  <img src="/logo/ubuntu.svg" alt="" class="h-6 w-6 flex-shrink-0" />
                  <span class="text-sm font-medium leading-tight max-sm:w-min">{{ version.title }}</span>
                </div>
              </RadioGroupOption>
            </div>
          </RadioGroup>
          <small id="version_message" class="error_message text-xs text-danger"></small>
        </section>

        <section class="grid gap-5 p-5 md:grid-cols-2">
          <div>
            <h2 :class="titleClass"><label for="region">{{ $t("Location") }}</label></h2>
            <select id="region" v-model="server.region" name="region" :class="['field mt-3', { 'skeleton-field': fetchingRegions }]" :disabled="fetchingRegions">
              <option :value="null">{{ $t("Select a Server Location") }}</option>
              <option v-for="region in selectRegion" :key="region.value" :value="region.value">{{ region.name }}</option>
            </select>
            <small id="region_message" class="error_message text-xs text-danger"></small>
          </div>
          <div v-if="selectPlan.length && server.provider === 'lightsail'">
            <h2 :class="titleClass"><label for="availabilityZone">{{ $t("Availability Zone") }}</label></h2>
            <select id="availabilityZone" v-model="server.availabilityZone" name="location" class="field mt-3">
              <option :value="null">{{ $t("Select an availability zone") }}</option>
              <option v-for="zone in selectAvailability" :key="zone.zoneName" :value="zone.zoneName">{{ zone.zoneName }}</option>
            </select>
            <small id="availabilityZone_message" class="error_message text-xs text-danger"></small>
          </div>
        </section>

        <section class="p-5">
          <h2 :class="titleClass">{{ $t("Plan") }}</h2>
          <div v-if="refreshing" class="mt-3 space-y-2"><Skeleton v-for="n in 5" :key="n" class="h-11" /></div>
          <p v-else-if="!selectPlan.length" class="mt-3 rounded-lg border border-dashed border-line px-4 py-6 text-center text-sm text-muted-fg">
            {{ server.region === null ? $t("Choose a location to see the plans.") : $t("No plans found") }}
          </p>
          <template v-else>
            <RadioGroup v-if="selectPlan.length > 1" v-model="server.plan" class="mt-3 flex flex-wrap gap-1.5">
              <RadioGroupLabel class="sr-only">{{ $t("Select a Plan") }}</RadioGroupLabel>
              <RadioGroupOption v-for="plan in selectPlan" :key="plan.name" v-slot="{ checked }" as="template" :value="plan.name">
                <div :class="['cursor-pointer rounded-lg border px-3 py-1.5 text-[13px] font-medium outline-none transition-colors focus-visible:ring-2 focus-visible:ring-brand', checked ? 'border-brand bg-brand/5 text-brand-text' : 'border-line text-muted-fg hover:text-foreground']">
                  {{ plan.name }}
                </div>
              </RadioGroupOption>
            </RadioGroup>
            <small id="plan_message" class="error_message text-xs text-danger"></small>
            <RadioGroup v-model="server.sizeSlug" class="mt-3 overflow-hidden rounded-lg border border-line text-sm">
              <RadioGroupLabel class="sr-only">{{ $t("Select a Plan") }}</RadioGroupLabel>
              <div aria-hidden="true" :class="[rowClass, 'h-11 bg-card-head font-medium text-muted-fg max-md:hidden']">
                <span></span><span v-if="named">{{ $t("Name") }}</span><span>{{ $t("Core(s)") }}</span><span>{{ $t("Memory") }}</span><span>{{ $t("Storage") }}</span><span>{{ $t("Bandwidth") }}</span><span class="text-right">{{ $t("Price per Month") }}</span>
              </div>
              <RadioGroupOption v-for="size in sizes" :key="size.slug" v-slot="{ checked, disabled }" as="template" :value="size.slug" :disabled="size.price > credits">
                <div
                  v-tooltip="size.price > credits ? $t('You don\'t have enough credits for this plan.') : ''"
                  :class="[rowClass, 'border-t border-line py-2.5 outline-none transition-colors focus-visible:bg-muted/60 max-md:first:border-t-0', checked ? 'bg-brand/5' : 'hover:bg-muted/50', disabled ? 'cursor-not-allowed opacity-50' : 'cursor-pointer']"
                >
                  <Icon :name="checked ? 'radio_button_checked' : 'radio_button_unchecked'" :class="checked ? 'text-brand-text' : 'text-muted-fg'" />
                  <span v-if="named" class="truncate font-medium max-md:hidden">{{ size.label || "-" }}</span>
                  <span class="max-md:hidden">{{ size.cpu_core }}</span>
                  <span class="max-md:hidden">{{ gb(size.ram_size_in_mb / 1024) }} GB</span>
                  <span class="max-md:hidden">{{ size.disk_size_in_gb }} GB</span>
                  <span class="max-md:hidden">{{ gb(size.bandwidth / 1000) }} TB</span>
                  <span class="min-w-0 md:hidden">
                    <span class="block font-medium">{{ describe(size) }}</span>
                    <span class="block text-xs text-muted-fg">{{ named && size.label ? `${size.label} · ` : "" }}{{ $t("{disk} GB storage, {traffic} TB traffic", { disk: size.disk_size_in_gb, traffic: gb(size.bandwidth / 1000) }) }}</span>
                  </span>
                  <span class="text-right font-medium tabular-nums">{{ formatMonthlyPrice(size.price) }}</span>
                </div>
              </RadioGroupOption>
            </RadioGroup>
            <small id="sizeSlug_message" class="error_message text-xs text-danger"></small>
          </template>
        </section>

        <section class="grid gap-5 p-5 md:grid-cols-2">
          <div>
            <h2 :class="titleClass"><label for="name">{{ $t("Server Name") }}</label></h2>
            <input id="name" v-model="server.name" type="text" name="server" class="field mt-3" :placeholder="$t('Enter Server Name')" />
            <small id="name_message" class="error_message text-xs text-danger"></small>
          </div>
          <div v-if="server.provider === 'linode'">
            <h2 :class="titleClass"><label for="password">{{ $t("Root Password") }}</label></h2>
            <div class="relative mt-3">
              <input id="password" v-model="server.linode_root_password" name="password" :type="showPassword ? 'text' : 'password'" :class="{ 'tracking-widest': !showPassword }" class="field pr-10 placeholder:tracking-normal" />
              <PasswordVisibility :showPassword="showPassword" @toggle="showPassword = !showPassword" />
            </div>
            <p class="mt-1.5 text-xs text-muted-fg">
              {{ $t("Note: Create a strong password with a mix of uppercase and lowercase letters, numbers, and symbols. Avoid dictionary words, repeated characters (aaa), sequences (abcd), and common patterns (qwerty).") }}
            </p>
            <small id="linode_root_password_message" class="error_message text-xs text-danger"></small>
          </div>
        </section>
      </div>

      <aside class="panel z-30 max-xl:sticky max-xl:bottom-0 max-xl:-mx-6 max-xl:-mb-8 max-xl:rounded-none max-xl:border-x-0 max-xl:border-b-0 max-xl:shadow-none max-sm:-mx-4 xl:sticky xl:top-[5.5rem]">
        <div class="hidden xl:block">
          <h2 class="rounded-t-2xl border-b border-line bg-card-head px-5 py-3.5 text-[15px] font-semibold tracking-tight">{{ $t("Summary") }}</h2>
          <dl class="space-y-2.5 p-5 text-sm">
            <div v-for="item in summary" :key="item.label" class="flex justify-between gap-4">
              <dt class="text-muted-fg">{{ $t(item.label) }}</dt>
              <dd :class="['min-w-0 text-right', item.value ? 'font-medium' : 'text-muted-fg']">{{ item.value || "-" }}</dd>
            </div>
          </dl>
        </div>
        <div class="flex items-center justify-between gap-4 px-6 py-3 max-sm:px-4 xl:block xl:px-5 xl:border-t xl:border-line xl:py-5">
          <div v-if="size" class="xl:flex xl:items-baseline xl:justify-between xl:gap-4">
            <p class="text-xs text-muted-fg xl:text-sm">{{ $t("Price per Month") }}</p>
            <p class="text-lg font-semibold tabular-nums tracking-tight xl:text-xl">{{ formatMonthlyPrice(size.price) }}</p>
          </div>
          <p v-else class="text-sm text-muted-fg xl:hidden">{{ server.region === null ? $t("Select a Server Location") : $t("Select a Plan") }}</p>
          <Button type="button" class="xl:mt-3.5 xl:w-full" :disabled="processing || unverified || !size" @click="createServer">
            <Icon v-if="processing" name="spinner" class="animate-spin" />
            {{ processing ? $t("Please wait...") : $t("Create Server") }}
          </Button>
        </div>
      </aside>
    </div>
  </template>
  <section v-else-if="error" class="panel mt-5 px-6 py-10 text-center">
    <p class="text-sm text-muted-fg">{{ error }}</p>
    <Button type="button" class="mt-4" @click="load">{{ $t("Try Again") }}</Button>
  </section>
  <CloudPlatformInfo v-else :isSetProviders="providerList.length > 0" :isSetBilling="isSetBilling" />
</template>

<script>
import { RadioGroup, RadioGroupLabel, RadioGroupOption } from "@headlessui/vue";
import CloudLogo from "@/CloudProviders.js";
import { mapState } from "pinia";
import { useAuthStore } from "@/store/auth";
import CloudPlatformInfo from "@/components/CloudPlatformInfo.vue";
export default {
  components: {
    RadioGroup,
    RadioGroupLabel,
    RadioGroupOption,
    CloudPlatformInfo,
  },
  computed: {
    isSetUp() {
      return !this.error && this.providerList.length > 0 && this.isSetBilling;
    },
    unverified() {
      return this.user?.email_verified_at === null;
    },
    named() {
      return ["hetzner", "linode"].includes(this.server.provider);
    },
    rowClass() {
      return [
        "grid grid-cols-[16px_minmax(0,1fr)_auto] items-center gap-3 px-4",
        this.named ? "md:grid-cols-[16px_minmax(0,1.6fr)_repeat(4,minmax(0,1fr))_minmax(0,1.3fr)]" : "md:grid-cols-[16px_repeat(4,minmax(0,1fr))_minmax(0,1.3fr)]",
      ];
    },
    sizes() {
      return this.selectPlan.find(({ name }) => name === this.server.plan)?.list ?? [];
    },
    size() {
      return this.sizes.find(({ slug }) => slug === this.server.sizeSlug);
    },
    summary() {
      return [
        { label: "Provider", value: this.cloudLogos[this.server.provider]?.title },
        { label: "Tech Stack", value: this.services.find(({ value }) => value === this.server.web_server)?.title },
        { label: "Operating System", value: this.selectVersion.find(({ value }) => value === this.server.version)?.title },
        { label: "Location", value: Object.values(this.selectRegion).find(({ value }) => value === this.server.region)?.name },
        { label: "Plan", value: this.size && this.describe(this.size) },
      ];
    },
    offeredVersions() {
      const offered = this.providerList.find(({ provider }) => provider === this.server.provider)?.ubuntu_versions;
      return offered ? this.selectVersion.filter(({ value }) => offered.includes(value)) : this.selectVersion;
    },
    ...mapState(useAuthStore, ["user"]),
    credits() {
      if (this.user) {
        return parseFloat(this.user.credits);
      }
    },
  },
  data() {
    return {
      titleClass: "text-sm font-semibold",
      tileClass: "cursor-pointer rounded-lg border outline-none transition-colors focus-visible:ring-2 focus-visible:ring-brand",
      chosenClass: "border-brand bg-brand/5 shadow-[inset_0_0_0_1px_var(--brand)]",
      idleClass: "border-line hover:border-muted-fg/50",
      breadcrumb: {
        title: "Servers",
        icon: "dns",
        pages: [{ name: "Servers", path: { name: "customerServers" } }, { name: "Create" }],
      },
      server: {
        provider: '',
        region: null,
        plan: null,
        web_server: "apache2",
        sizeSlug: "",
        price: "",
        name: "",
        availabilityZone: "",
        linode_root_password: "",
        version: "24",
        ssh_key: 0,
        add_public_key: "",
      },
      fetchingProviders: true,
      fetchingRegions: false,
      processing: false,
      showPassword: false,
      cloudLogos: CloudLogo,
      refreshing: false,
      providerId: null,
      providerList: [],
      isSetBilling: true,
      error: "",
      selectRegion: [],
      selectPlan: [],
      selectAvailability: [],
      selectVersion: [
        { title: "Ubuntu 22.04", value: "22" },
        { title: "Ubuntu 24.04", value: "24" },
        { title: "Ubuntu 26.04", value: "26" },
      ],
      services: [
        {
          id: 1,
          title: "Apache",
          features: ["Multiple PHP versions", "PHP-FPM Configuration", "MySQL/MariaDB", "Redis"],
          value: "apache2",
          img: "/service/apache.svg",
        },
        {
          id: 2,
          title: "Nginx",
          features: ["Multiple PHP versions", "PHP-FPM Configuration", "MySQL/MariaDB", "Redis"],
          value: "nginx",
          img: "/service/nginx.svg",
        },
        {
          id: 3,
          title: "OLS",
          features: ["OpenLiteSpeed", "Multiple PHP versions", "MySQL/MariaDB", "Redis"],
          value: "openlitespeed",
          img: "/logo/ols.svg",
        },
        {
          id: 4,
          title: "Node Stack",
          features: ["Nginx", "MongoDB", "Redis"],
          beta: true,
          img: "/svg/node.svg",
          value: "mern",
        },
        {
          id: 5,
          title: "Docker",
          features: ["Apps in containers"],
          value: "docker",
          img: "/svg/docker.svg",
        },
      ],
    };
  },

  watch: {
    "server.plan"(Val) {
      if (Val) {
        this.server.sizeSlug = "";
        this.server.price = this.selectPlan.find(({ name }) => name === Val).price;
      }
    },
    "server.provider"(Val) {
        this.server.web_server = 'apache2';
        this.server.version = '24';
        this.server.region = null;
        this.server.plan = null;
        this.server.sizeSlug = '';
        this.server.name = '';
        this.server.availabilityZone = '';
        this.server.linode_root_password = '';    
        this.selectRegion = [];
        this.selectPlan = [];
        this.selectAvailability = [];
        
        this.providerList.find((provider) => {
        if (provider.provider === Val) {
            this.providerId = provider.id;
        }
        });
        
        this.fetchRegion();
  },

    "server.region"(Val) {
      this.server.plan = null;
      this.selectPlan = [];
      this.selectAvailability = [];
      this.refreshing = false;
      this.server.availabilityZone = null;
      if (this.server.provider === "lightsail" && Val) {
        this.fetchAvailabillity();
        this.fetchPlan();
      } else if (Val) {
        this.fetchPlan();
      }
    },
    "server.sizeSlug"(Val) {
      this.selectPlan.find((plan) => {
        if (plan.name === this.server.plan) {
          plan.list.find((value) => {
            if (value.slug === Val) {
              this.server.price = value.price;
            }
          });
        }
      });
    },
  },

  mounted() {
    this.load();
  },
  methods: {
    async load() {
      this.fetchingProviders = true;
      this.error = "";
      await Promise.all([this.getProviders(), this.getBilling()]).catch(({ response }) => {
        this.error = response?.data?.message || this.$t("Something went wrong. Please try again.");
      });
      this.fetchingProviders = false;
    },
    gb: (amount) => Number(Number(amount).toFixed(1)),
    describe({ cpu_core, ram_size_in_mb }) {
      return this.$t("{n} Core · {ram} GB RAM | {n} Cores · {ram} GB RAM", { ram: this.gb(ram_size_in_mb / 1024) }, Number(cpu_core));
    },
    async getBilling() {
      await this.$axios
        .get("/enable-providers")
        .then(({ data }) => {
          this.isSetBilling = data.basic_details !== null;
        });
    },
    async getProviders() {
      await this.$axios
        .get("/cloud-providers")
        .then(({ data }) => {
          this.providerList = data.cloud_providers;
          if (this.providerList.length) this.server.provider = this.providerList[0].provider;
        });
    },
    async fetchRegion() {
      if (this.user.email_verified_at === null) {
        return;
      }
      const id = this.providerId;
      this.fetchingRegions = true;
      await this.$axios
        .get(`/cloud-providers/${id}/regions`)
        .then(({ data }) => {
          // A slow answer for a provider that was left must not replace the new one.
          if (id === this.providerId) this.selectRegion = data;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          if (id === this.providerId) this.fetchingRegions = false;
        });
    },

    async fetchPlan() {
      const { region } = this.server;
      const id = this.providerId;
      const left = () => region !== this.server.region || id !== this.providerId;
      this.refreshing = true;
      await this.$axios
        .get(
          `/cloud-providers/${id}/sizes?region=${region}`
        )
        .then(({ data }) => {
          // A slow answer for a location that was left must not replace the new plans.
          if (left()) return;
          this.selectPlan = data.sizes;
          if (data.sizes.length > 0) {
            this.server.plan = data.sizes[0].name;
            this.server.price = data.sizes[0].price;
          }
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          if (!left()) this.refreshing = false;
        });
    },
    async fetchAvailabillity() {
      await this.$axios
        .get(
          `/cloud-providers/${this.providerId}/regions?region=${this.server.region}`
        )
        .then(({ data }) => {
          this.selectAvailability = data.region_zones;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        });
    },
    async createServer() { 
      this.processing = true;
      this.hideError();
      await this.$axios.post("/servers", this.server)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.$router.push({
            name: "InstallationStatus",
            params: { server: data.server.id }
          });
        })
        .catch(({ response }) => {
          if(response.status === 422) {
            this.displayError(response.data);
          } else {
            this.$toast.error(response.data.message);
          }
        })
        .finally(() => {
          this.processing = false;
        });
    }
  },
};
</script>
