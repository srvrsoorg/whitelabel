<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <p class="text-2xl font-semibold tracking-tight pt-3 pb-5 text-foreground">Set Plans</p>
  <div class="w-fit">
    <div
      class="panel h-full flex items-center gap-7 px-5 py-3"
      v-if="cloudProvider"
    >
      <div>
        <h2 class="text-sm text-muted-fg">Cloud Provider</h2>
        <h5 class="text-lg font-medium">
          {{ CloudLogos[cloudProvider.provider].title }}
        </h5>
      </div>
      <img
        v-if="CloudLogos"
        :src="CloudLogos[cloudProvider.provider].logo"
        class="w-14 h-auto"
        alt=""
      />
    </div>
  </div>
  <div class="flex justify-end md:mt-0 mt-4" v-if="plans.region">
    <label for="toggleAllSizes" class="flex items-center w-fit cursor-pointer bg-sa-50 px-4 py-2 rounded-lg border border-sa-200 hover:bg-sa-100 transition-colors duration-200">
      <input
          type="checkbox"
          id="toggleAllSizes"
          class="h-4 w-4 cursor-pointer rounded border-line focus:ring-0"
          v-model="isAllSizesVisibleChecked"
        />
        <span class="ml-2 text-sm font-medium text-foreground">
            Activate all sizes for {{ regions.find(r => r.value === plans.region)?.name }}
        </span>
    </label>
  </div>
  <div
    class="grid md:grid-cols-2 grid-cols-1 my-5 mb-2 xl:gap-x-32 md:gap-x-20 gap-4"
    v-if="regions.length > 0"
  >
    <div class="space-y-1.5">
      <div>
        <label
          for="Server Location"
          class="block text-sm whitespace-nowrap required text-foreground font-medium"
        >
          Server Location
        </label>
      </div>
      <div>
        <select
          name=""
          v-model="this.plans.region"
          @change="fetchSizes"
          id=""
          class="field"
        >
          <option value="" disabled selected>Select Server Location</option>
          <option
            :value="region.value"
            v-for="region in regions"
            :key="region"
            :disabled="!region.available"
          > 
            {{ region.name }}
            <span v-if="isInPlan(region.value)" class="text-brand-text"
              >(in Plan)</span
            >
          </option>
        </select>
        <small
          id="region_name_message"
          class="text-danger error_message text-xs"
        ></small>
      </div>
    </div>
    <div
      v-if="sizes.length > 0"
      class="space-y-1.5"
    >
      <div>
        <label
          for="Server Instance Size"
          class="block text-sm whitespace-nowrap required text-foreground font-medium"
        >
          Server Instance Type
        </label>
      </div>
      <div>
        <select
          name=""
          v-model="this.currentTab"
          id=""
          class="field custom-select"
        >
          <option :value="size.name" v-for="size in sizes" :key="size">
            {{ size.name }}
          </option>
        </select>
        <small
          id="password_message"
          class="text-danger error_message text-xs"
        ></small>
      </div>
    </div>
  </div>
  <div class="h-full overflow-x-auto rounded-md shadow mt-5" v-if="sizes.length > 0">
  <table class="w-full">
    <thead class="bg-card-head sticky top-0 min-w-full whitespace-nowrap">
      <tr>
        <th v-if="this.cloudProvider.provider === 'hetzner' || cloudProvider.provider === 'linode'" class="px-4 mx-10 py-4 text-left text-sm font-medium text-foreground">Name</th>
        <th class="px-4 mx-10 py-4 text-left text-sm font-medium text-foreground">Core(s)</th>
        <th class="px-4 mx-10 py-4 text-left text-sm font-medium text-foreground">Memory</th>
        <th class="px-4 mx-10 py-4 text-left text-sm font-medium text-foreground">Storage</th>
        <th class="px-4 mx-10 py-4 text-left text-sm font-medium text-foreground">Bandwidth</th>
        <th class="px-4 mx-10 py-4 text-left text-sm font-medium text-foreground">Price</th>
         <th
          class="px-4 mx-10 py-4 text-left text-sm font-medium text-foreground flex items-center gap-1"
        >
          {{ `Amount (${currencySymbol})` }}
          <span class="text-brand-text cursor-pointer inline-flex" v-tooltip="`This input field allows setting a custom price that users will be charged when they create a server. The value entered here will be shown to users instead of the actual provider price and will be used for billing purposes.`"><Icon name="info" :size="16" /></span>
        </th>
        <th class="px-4 mx-10 py-4 text-left text-sm font-medium text-foreground tracking-wider">
            <label for="toggleAllPlan" class="cursor-pointer">Active</label>
            <input
                type="checkbox"
                id="toggleAllPlan"
                class="h-4 w-4 ml-2 cursor-pointer rounded border-line focus:ring-0"
                v-model="isAllVisibleChecked"
            />
        </th>
      </tr>
    </thead>

    <tbody class="bg-card divide-y divide-line">
      <tr
        class="hover:bg-muted/50"
        v-for="(size, index) in sizeList"
        :key="size.slug"
      >
      <td
          class="whitespace-nowrap px-4 py-3"
          v-if="cloudProvider.provider == 'hetzner' || cloudProvider.provider == 'linode'"
        >
          {{ size.label ? size.label : "-" }}
        </td>

        <td class="whitespace-nowrap py-3 px-4">
          {{ size.cpu_core }}
        </td>

        <td class="whitespace-nowrap py-3 px-4">
          {{ (size.ram_size_in_mb / 1024).toFixed(1) }} GB
        </td>

        <td class="whitespace-nowrap py-3 px-4">
          {{ size.disk_size_in_gb }} GB
        </td>

        <td class="whitespace-nowrap py-3 px-4">
          {{(size.bandwidth*0.001).toFixed(1) }} TB 
        </td>
        <td class="whitespace-nowrap px-4 py-3">
            {{ currency === 'EUR' ? "€" : "$" }}{{ size.price }} / Month
        </td>

        <td class="whitespace-nowrap px-4 py-3">
          <input
            type="text"
            :id="`amount_${index}`"
            v-model="size.amount"
            class="field"
          />
        </td>

        <td class="px-4 py-3">
          <Switch
            v-model="size.is_visible"
            :class="[
              size.is_visible
                ? 'bg-brand'
                : 'bg-field',
              'relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-0',
            ]"
          >
            <span class="sr-only">Active</span>
            <span
              aria-hidden="true"
              :class="[
                size.is_visible ? 'translate-x-5' : 'translate-x-0',
                'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out',
              ]"
            />
          </Switch>
        </td>
      </tr>
    </tbody>
  </table>
  </div>
  <div v-else class="mt-5">
    <TableSkeleton :heads="7" v-if="refreshing" />
  </div>
  <div class="mt-5 text-end" v-if="plans.region && sizes.length > 0">
    <Button @click="save" :disabled="processing">
      <Icon v-if="processing" name="spinner" class="animate-spin" />
      {{ processing ? "Please wait..." : "Save" }}
    </Button>
  </div>
</template>

<script>
import CloudLogos from "@/CloudProviders";
import {
  Switch,
  RadioGroup,
  RadioGroupLabel,
  RadioGroupOption,
} from "@headlessui/vue";
import { CheckCircleIcon } from "@heroicons/vue/20/solid";

export default {
  name:"setPlan",
  data() {
    return {
      breadcrumb: {
        icon: "rule_settings",
        pages: [
          {
            name: "Integrations",
          },
          {
            name: "Cloud Providers",
            path: { name: "integrateCloudPlatForms" }
          },
          {
            name: "Set Plans",
          },
        ],
      },
      CloudLogos: CloudLogos,
      cloudProvider: null,
      regions: [],
      sizes: [],
      plans: { region: "" },
      serverPlans: [],
      currentTab: "",
      processing: false,
      refreshing:false,
      currency: 'USD',
      currencySymbol:'$'
    };
  },
  components: {
    CloudLogos,
    RadioGroup,
    RadioGroupLabel,
    RadioGroupOption,
    CheckCircleIcon,
    Switch,
  },
  computed: {
    cloudProviderId() {
      return this.$route.params.id;
    },
    sizeList() {
      const selectedSize = this.sizes.find(
        (size) => size.name === this.currentTab
      );
      return selectedSize ? selectedSize.list : [];
    },
    isAllSizesVisibleChecked: {
      get() {
        return this.sizes.length > 0 && 
          this.sizes.every(size => 
            size.list.every(row => row.is_visible)
          );
      },
      set(value) {
        this.sizes.forEach(size => {
          size.list.forEach(row => {
            row.is_visible = value;
          });
        });
      }
    },
    isAllVisibleChecked: {
    get() {
      const current = this.sizes.find(s => s.name === this.currentTab);
      return current?.list?.length > 0 && current.list.every(row => row.is_visible);
    },
    set(value) {
      const current = this.sizes.find(s => s.name === this.currentTab);
      if (current?.list) {
        current.list.forEach(row => {
          row.is_visible = value;
        });
      }
    }
  }
  },
  created() {
    this.fetchCloudProvider();
    this.fetchPlans();
    this.fetchRegions();
    this.fetchSizes();
    this.currencySymbol = window?.siteSettings?.currency_symbol || '$';
  },
  methods: {
    isInPlan(regionValue) {
      return this.serverPlans.some(
        (plan) =>
          plan.region === regionValue &&
          plan.plans.some((subPlan) => subPlan.visible === 1)
      );
    },
    fetchCloudProvider() {
      this.$axios
        .get(`/admin/cloud-providers/${this.cloudProviderId}`)
        .then(({ data }) => {
          this.cloudProvider = { id: this.cloudProviderId, ...data };
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
    },
    fetchPlans() {
      this.$axios
        .get(`/admin/cloud-providers/${this.cloudProviderId}/plans`)
        .then(({ data }) => {
          this.serverPlans = data.plans;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
    },
    fetchRegions() {
      const loader = this.$loading.show();
      this.$axios
        .get(`/admin/cloud-providers/${this.cloudProviderId}/regions`)
        .then(({ data }) => {
          this.regions = data;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        }).finally(()=>{
          loader.hide()
        });
    },
    async fetchSizes() {
      if (this.plans.region == "") return;
      this.currentTab = "";
      this.sizes = [];
      this.refreshing = true
      this.$axios
        .get(
          `/admin/cloud-providers/${this.cloudProviderId}/sizes?region=${this.plans.region}`
        )
        .then(({ data }) => {
          this.currency = data.currency ?? 'USD'
          var region = this.serverPlans.find((row) => {
            return row.region == this.plans.region;
          });
          if (data.sizes.length) {
            var formattedData = data.sizes.map((size) => {
              var sizes = size.list.map((row) => {
                if (region && region.plans) {
                  var plan = region.plans.find((selectedPlan) => {
                    return selectedPlan.size_slug == row.slug;
                  });

                  if (plan) {
                    row.amount = plan.price_per_month;

                    if (plan.visible) {
                      row.is_visible = true;
                    } else {
                      row.is_visible = false;
                    }

                    if (plan.is_recommended) {
                      row.is_recommended = true;
                    } else {
                      row.is_recommended = false;
                    }

                    if (plan.is_popular) {
                      row.is_popular = true;
                    } else {
                      row.is_popular = false;
                    }
                  } else {
                    row.amount = row.price;
                    row.is_visible = false;
                    row.is_popular = false;
                    row.is_recommended = false;
                  }
                } else {
                  row.amount = row.price;
                  row.is_visible = false;
                  row.is_popular = false;
                  row.is_recommended = false;
                }
                return row;
              });

              return {
                name: size.name,
                list: sizes,
              };
            });

            this.sizes = formattedData;
            this.currentTab = formattedData[0].name;
          }
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.refreshing = false
        });
    },
    save() {
      this.processing = true;
      const sizesArr = this.sizes.flatMap((size) => size.list);
      const region = this.regions.find(
        (row) => row.value === this.plans.region
      );
      const payload = {
        provider: this.cloudProvider.provider,
        region: this.plans.region,
        region_code: region?.country_code || "",
        plans: sizesArr,
      };

      this.$axios
        .post(`/admin/cloud-providers/${this.cloudProviderId}/plans`, payload)
        .then(({ data }) => {
          this.$toast.success(data.message);
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.processing = false;
          this.fetchPlans();
        }); 
    },
  },
};
</script>
