<?php

namespace App\Http\Controllers\Server;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\Admin\Configuration\CloudProvider;
use App\Models\Admin\BillingDetail;
use App\Models\Server\Server;
use App\Models\Server\ServerUpgrade;
use App\Models\User;
use App\Enums\CloudProvider as CloudProviderEnum;
use App\Enums\RemovalReason;
use App\Jobs\Server\InstanceDetail;
use App\Http\Utilities\Client;
use App\Http\Helper;
use App\Services\Cloud\UbuntuImages;
use App\Helpers\MailText;
use App\Rules\ServerNameRule;
use App\Services\Central\CentralApi;
use App\Services\Central\CentralException;
use App\Services\Server\CentralServers;
use App\Services\Server\InstallSteps;
use App\Services\Server\ServerCreation;
use App\Services\Server\ServerPage;
use App\Services\Server\ServerRemoval;
use App\Interfaces\Server\ServerRepositoryInterface;
use Exception, Storage;

class ServerController extends Controller
{
    private $serverRepository;

    /**
     * Create a new instance of the controller.
     *
     * @param  \App\Repositories\ServerRepositoryInterface  $serverRepository
     * @return void
     */
    public function __construct(ServerRepositoryInterface $serverRepository)
    {   
        // Set the product name from the application configuration
        $this->productName = Helper::plainTitle();

        // Apply middleware to verify ownership of the resource
        $this->middleware('verifyOwnership');

        // Inject the server repository dependency
        $this->serverRepository = $serverRepository;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        try {
            // Retrieve the search query from the request
            $search = request()->get('search');
            
            // Retrieve the authenticated user
            $user = auth()->user();
            
            // Retrieve servers associated with the user, along with their plans
            $servers = $user->servers()->with(['plan'])
                // What this customer pays, not the plan's price of today; null while nothing is charged.
                ->withMax('subscription as monthly_price', 'monthly_price')
                ->withCasts(['monthly_price' => 'float'])
                ->when($search, function($query) use ($search) {
                // Filter servers by name if search query is provided
                $query->where('name', 'like', '%' . $search . '%');
            })->orderByDesc('created_at')
            ->paginate(request()->input('per_page'));

            // Return JSON response with the paginated servers
            return response()->json(['servers' => $servers, 'counts' => $this->counts($user)], 200);
        } catch (Exception $e) {
            // Log the exception
            report($e);
            
            // Return JSON response with error message
            return response()->json(['message' => "The servers could not be loaded. Please try again."], 500);
        }
    }

    /**
     * All servers of the customer by state, whatever page or search the list shows. As stored:
     * "connected" is a finished installation, not a check. Only a server from v7 can be "disconnected".
     *
     * @return array{connected: int, disconnected: int, installing: int, failed: int, total: int}
     */
    private function counts(User $user): array
    {
        $states = $user->servers()->toBase()
            ->selectRaw("case agent_status when '1' then 'connected' when '0' then 'disconnected' when 'failed' then 'failed' else 'installing' end as state, count(*) as total")
            ->groupBy('state')->pluck('total', 'state');

        $counts = [];
        foreach (['connected', 'disconnected', 'installing', 'failed'] as $state) {
            $counts[$state] = (int) ($states[$state] ?? 0);
        }

        return [...$counts, 'total' => array_sum($counts)];
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        // Check if any billing details exist in the database
        if(!BillingDetail::exists()) {
            return response()->json(['message' => 'You can\'t create a server yet. Please open a support ticket.'], 500);
        }

        // Retrieve the authenticated user
        $user = auth()->user();

        // Check if email not verify
        if(!$user->email_verified_at) {
            return response()->json(['message' => 'Please confirm your email address first.'], 400);
        }

        // Validations
        $this->validateRequest($request);

        try {

            $requestedVersion = $request->version;

            // Check if the user has insufficient credits
            if ($user->credits <= 0) {
                return response()->json([
                    'message' => 'You need more credits to create a server.'
                ], 500);
            }

            // Retrieve cloud provider based on the requested provider
            $cloudProvider = CloudProvider::whereProvider($request->provider)->whereVisible(true)->first();

            // Check conditions
            $conditionCheck = $this->checkConditions($request, $cloudProvider, $user);
            if (!$conditionCheck['success']) {
                return response()->json([
                    'message' => $conditionCheck['message']
                ], $conditionCheck['status']);
            }

            $serverKeyName = Helper::generateUniqueToken(32, "cloud_provider_ssh_keys", "key");
            $keyName = Helper::generateUniqueSshKeyName();
            $sshKey = $cloudProvider->key;
            $instanceName = Helper::renameInstanceName($cloudProvider->provider, $request->name);

            // Create Server Instance 
            if($cloudProvider->provider == CloudProviderEnum::LIGHTSAIL()) {
                // Call the new function to handle Lightsail instance creation
                $instanceId = $this->handleLightsailInstanceCreation($cloudProvider, $request, $sshKey, $keyName, $serverKeyName, $instanceName);
                
            } else if($cloudProvider->provider == CloudProviderEnum::DIGITALOCEAN()) {
                // Call the new function to handle DigitalOcean instance creation
                $instanceId = $this->handleDigitalOceanInstanceCreation($cloudProvider, $request, $sshKey, $keyName, $serverKeyName, $instanceName);

            } else if($cloudProvider->provider == CloudProviderEnum::LINODE()) {
                // Call the new function to handle Linode instance creation
                $instanceId = $this->handleLinodeInstanceCreation($cloudProvider, $request, $sshKey, $keyName, $serverKeyName, $instanceName);

            } else if($cloudProvider->provider == CloudProviderEnum::HETZNER()) {
                // Call the new function to handle Hetzner instance creation
                $instanceId = $this->handleHetznerInstanceCreation($cloudProvider, $request, $sshKey, $keyName, $serverKeyName, $instanceName);

            } else if($cloudProvider->provider == CloudProviderEnum::VULTR()) {
                // Call the new function to handle Vultr instance creation
                $instanceId = $this->handleVultrInstanceCreation($cloudProvider, $request, $sshKey, $keyName, $serverKeyName, $instanceName);

            }

            // Get the provider SSH key
            $providerSshKey = $cloudProvider->sshKeys()->first();
            if($cloudProvider->provider == CloudProviderEnum::LIGHTSAIL()) {
                $providerSshKey = $cloudProvider->sshKeys()->where('region', $request->region)->first();
            }

            // Get the Server Plan
            $plan = $cloudProvider->plans()->whereRegion($request->region)->where("size_slug", $request->sizeSlug)->onSale()->first();

            // Create ssh key detail
            $serverInstance = $cloudProvider->serverInstances()->create([
                "instance_id" => $instanceId,
                "name" => $instanceName,
                "version" => $request->version,
                "key" => $providerSshKey->key,
                "region" => $request->region,
                "region_zone" => $request->availabilityZone
            ]);

            // Store Server Details
            $server = $serverInstance->server()->create([
                'user_id' => $user->id,
                "cloud_provider_id" => $cloudProvider->id,
                "plan_id" => $plan->id,
                "name" => $request->name,
                "ip" => "8.8.8.8",
                "provider_name" => $cloudProvider->provider,
                "web_server" => $request->web_server,
                "version" => $requestedVersion.".04",
                "key" => Helper::generateUniqueToken(32,'servers','key'),
                // Chosen on the server itself in v8.
                "database_type" => "",
            ]);
            // What the customer agreed to pay, kept until the server is ready and charged.
            $server->metas()->create(['name' => 'monthly_price', 'value' => $plan->price_per_month]);

            // Determine the delay time in seconds based on the cloud provider
            if($cloudProvider->provider == CloudProviderEnum::VULTR()) {
                $delayTime = 300;  // If the cloud provider is VULTR
            } else {
                $delayTime = 150;  // For all other cloud providers
            }

            //job for server instance setup
            InstanceDetail::dispatch($server)->onQueue('instanceDetail')->delay(now()->addSeconds($delayTime));

            // Create activity
            ActivityLog::customer(auth()->user(), 'Server', 'Create', LogLine::of('Creation of server :server started.', ['server' => $server->name]));
            
            // Success response
            return response()->json([
                'message' => "Your server is being created.",
                'server' => $server
            ],200);
        } catch (Exception $e) {
            report($e);

            // Return an error response
            $message = $e->getMessage() ? $e->getMessage() : "Error occurred while creating server!";
            return response()->json(['message' => $message], 500);
        }
    }

    /**
     * Validate the incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return void
     */
    private function validateRequest(Request $request)
    {
        // Retrieve list of visible cloud providers
        $providers = CloudProvider::where('visible', true)->pluck('provider')->toArray();

        // Validate request data
        $request->validate([
            "provider" => ["required", "in:" . implode(",", $providers)],
            "version" => "required|in:22,24,26",
            "name" => ['required', 'string', 'regex:/^[a-zA-Z0-9](?!.*--)(?!.*\.\.)[a-zA-Z0-9-\.]*$/', 'max:55', new ServerNameRule],
            "web_server" => ["required", Rule::in(array_keys(InstanceDetail::STACKS))],
            "region" => "required|string",
            "availabilityZone" => "nullable|required_if:provider,lightsail|string",
            "sizeSlug" => "required",
            "price" => "required|numeric",
            "linode_root_password" => ["nullable","required_if:provider,linode","string","min:11","max:128","regex:/(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*#?&])[A-Za-z\d@$!%*#?&]{11,128}/"],
        ],[
            'region.required' => "The location field is required.",
            'availabilityZone.required_if' => 'The availability zone field is required.',
            'sizeSlug' => "Please select your plan.",
            'linode_root_password.required_if' => 'The linode root password field is required.',
            'linode_root_password.regex' => "Password does not meet strength requirement."
        ]);
    }

    /**
     * Check conditions for server creation.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Admin\Configuration\CloudProvider  $cloudProvider
     * @param  \App\Models\User  $user
     * @return array
     */
    private function checkConditions($request, $cloudProvider, $user)
    {
        // Check if cloud provider exists
        if (!$cloudProvider) {
            return ['success' => false, 'message' => 'This cloud provider was not found.', 'status' => 404];
        }

        // Check if selected plan exists for the specified region and size slug
        if (!$plan = $cloudProvider->plans()->whereRegion($request->region)->where("size_slug", $request->sizeSlug)->onSale()->first()) {
            return ['success' => false, 'message' => 'This plan is not available any more. Please choose another one.', 'status' => 404];
        }

        if($user->credits < $plan->price_per_month) {
            return ['success' => false, 'message' => __('You need :amount more credits for this plan.', ['amount' => MailText::money(ceil(round(($plan->price_per_month - $user->credits) * 100, 4)) / 100)]), 'status' => 500];
        }

        $providerVersions = UbuntuImages::AT;

        // Check if provider is valid
        if (!array_key_exists($request->provider, $providerVersions)) {
            return ['success' => false, 'message' => "Invalid provider!", 'status' => 500];
        }

        // Ensure the requested version is supported
        if (!array_key_exists($request->version, $providerVersions[$request->provider])) {
            return [
                'success' => false,
                'message' => __('Ubuntu :version is not available at this cloud provider. Please choose another version.', ['version' => $request->version.'.04']),
                'status' => 500
            ];
        }

         // Check if version is supported
        $request->version = $providerVersions[$request->provider][$request->version];

        return ['success' => true];
    }

    /**
     * Handle the creation of a Lightsail instance.
     *
     * @param  mixed  $cloudProvider An object or array containing cloud provider details.
     * @param  \Illuminate\Http\Request  $request The HTTP request containing the instance details.
     * @param  string  $sshKey The SSH key for instance access.
     * @param  string  $keyName The name of the SSH key.
     * @param  string  $serverKeyName The key name for the server.
     * @param  string  $instanceName The name of the Lightsail instance.
     * @return void
     */
    private function handleLightsailInstanceCreation($cloudProvider, $request, $sshKey, $keyName, $serverKeyName, $instanceName)
    {
        // Get the Lightsail client
        $client = Client::lightsail($cloudProvider->access_key, $cloudProvider->access_secret, $request->region);

        // Get the provider SSH key
        $providerSshKey = $cloudProvider->sshKeys()->where('region', $request->region)->first();

        // If provider SSH key doesn't exist, create it
        if ($providerSshKey == null) {
            $sshKeyData = Client::storeServerInstanceSshKey($sshKey, $cloudProvider, $keyName, $request->region);
            if (isset($sshKeyData['error'])) {
                // Error response
                throw new \Exception($sshKeyData['message']);
            }

            // Create SSH key detail
            $providerSshKey = $cloudProvider->sshKeys()->create([
                "name" => $keyName,
                "ssh_key_id" => $sshKeyData['operation']['id'],
                "region" => $request->region,
                "key" => $serverKeyName
            ]);
        } else {
            // If provider SSH key exists, retrieve it
            try {
                $sshKeyData = $client->getKeyPair(["keyPairName" => $providerSshKey->name]);
            } catch (AwsException $aws) {
                // If retrieval fails, recreate the SSH key
                $sshKeyData = Client::storeServerInstanceSshKey($sshKey, $cloudProvider, $providerSshKey->name, $request->region);
                if (isset($sshKeyData['error'])) {
                    // Error response
                    throw new \Exception($sshKeyData['message']);
                }

                $providerSshKey->ssh_key_id = $sshKeyData['operation']['id'];
                $providerSshKey->save();
            }
        }

        // Create instance in Lightsail
        try {
            $instance = $client->createInstances([
                'availabilityZone' => $request->availabilityZone,
                'blueprintId' => $request->version,
                'bundleId' => $request->sizeSlug,
                'instanceNames' => [$instanceName],
                'keyPairName' => $providerSshKey->name,
                'tags' => [
                    [
                        'key' => $this->productName,
                        'value' => "Created by " . $this->productName . ".",
                    ],
                ]
            ]);

            $instanceId = null;

            // Return the instance ID or any other relevant data
            return $instanceId;
        } catch (AwsException $aws) {
            report($aws);
            // Error response
            throw new \Exception($aws->getAwsErrorMessage());
        }
    }

    /**
     * Handle the creation of a DigitalOcean instance.
     *
     * @param  mixed  $cloudProvider An object or array containing cloud provider details.
     * @param  \Illuminate\Http\Request  $request The HTTP request containing instance details.
     * @param  string  $sshKey The SSH key for instance access.
     * @param  string  $keyName The name of the SSH key.
     * @param  string  $serverKeyName The key name for the server.
     * @param  string  $instanceName The name of the DigitalOcean instance.
     * @return void
     */
    private function handleDigitalOceanInstanceCreation($cloudProvider, $request, $sshKey, $keyName, $serverKeyName, $instanceName)
    {
        // Get the provider SSH key
        $providerSshKey = $cloudProvider->sshKeys()->first();

        // If provider SSH key doesn't exist, create it
        if ($providerSshKey == null) {
            $sshKeyData = Client::storeServerInstanceSshKey($sshKey, $cloudProvider, $keyName);
            if (isset($sshKeyData['error'])) {
                // Error response
                throw new \Exception($sshKeyData['message']);
            }

            $sshKeyData = json_decode($sshKeyData);

            // Create SSH key detail
            $providerSshKey = $cloudProvider->sshKeys()->create([
                "name" => $keyName,
                "ssh_key_id" => $sshKeyData->ssh_key->id,
                "key" => $serverKeyName
            ]);
        } else {
            // If provider SSH key exists, check if it exists in the provider account
            $sshKeyData = Client::digitalOcean("account/keys/$providerSshKey->ssh_key_id", "GET", $cloudProvider->access_key);

            // If SSH key doesn't exist in the provider account, add it
            if (isset($sshKeyData['error'])) {
                $sshKeyData = Client::storeServerInstanceSshKey($sshKey, $cloudProvider, $providerSshKey->name);
                if (isset($sshKeyData['error'])) {
                    // Error response
                    throw new \Exception($sshKeyData['message']);
                }
                $sshKeyData = json_decode($sshKeyData);
                $providerSshKey->ssh_key_id = $sshKeyData->ssh_key->id;
                $providerSshKey->save();
            }
        }

        // Create instance in DigitalOcean
        try {
            $requestData = [
                'name' => $instanceName,
                'region' => $request->region,
                'size' => $request->sizeSlug,
                'image' => $request->version,
                'ssh_keys' => [$providerSshKey->ssh_key_id],
                'backups' => false,
                'ipv6' => false
            ];

            $dropletInstance = Client::digitalOcean("droplets", "POST", $cloudProvider->access_key, json_encode($requestData));

            if (isset($dropletInstance['error'])) {
                // Error response
                $message = isset($dropletInstance['message']) ? $dropletInstance['message'] : "Error occurred while creating digitalocean instance!";
                throw new \Exception($message);
            }

            $dropletInstance = json_decode($dropletInstance);
            $instanceId = $dropletInstance->droplet->id;

            // Return the instance ID or any other relevant data
            return $instanceId;
        } catch (\Exception $e) {
            report($e);
            // Error response
            $message = $e->getMessage() ? $e->getMessage() : "Error occurred while creating digitalocean instance!";
            throw new \Exception($message);
        }
    }

    /**
     * Handle the creation of a Linode instance using the provided cloud provider details.
     *
     * @param  mixed  $cloudProvider An object or array containing cloud provider details.
     * @param  \Illuminate\Http\Request  $request The HTTP request containing instance details.
     * @param  string  $sshKey The SSH key for instance access.
     * @param  string  $keyName The name of the SSH key.
     * @param  string  $serverKeyName The key name used for the server.
     * @param  string  $instanceName The name to assign to the Linode instance.
     * @return void
     */
    private function handleLinodeInstanceCreation($cloudProvider, $request, $sshKey, $keyName, $serverKeyName, $instanceName)
    {
        // Get the provider SSH key
        $providerSshKey = $cloudProvider->sshKeys()->first();

        // If provider SSH key doesn't exist, create it
        if ($providerSshKey == null) {
            $sshKeyData = Client::storeServerInstanceSshKey($sshKey, $cloudProvider, $keyName);
            if (isset($sshKeyData['error'])) {
                // Error response
                throw new \Exception($sshKeyData['message']);
            }
            $sshKeyData = json_decode($sshKeyData);

            // Create SSH key detail
            $providerSshKey = $cloudProvider->sshKeys()->create([
                "name" => $keyName,
                "ssh_key_id" => $sshKeyData->id,
                "key" => $serverKeyName
            ]);

        } else {
            $sshKeyData = Client::linode("profile/sshkeys/$providerSshKey->ssh_key_id", "GET", $cloudProvider->access_key);

            if (isset($sshKeyData['error'])) {
                $sshKeyData = Client::storeServerInstanceSshKey($sshKey, $cloudProvider, $providerSshKey->name);
                if (isset($sshKeyData['error'])) {
                    // Error response
                    throw new \Exception($sshKeyData['message']);
                }

                $sshKeyData = json_decode($sshKeyData);
                $providerSshKey->ssh_key_id = $sshKeyData->id;
                $providerSshKey->save();
            }
        }

        // Create instance in Linode
        try {
            $requestData = [
                'label' => $instanceName,
                'region' => $request->region,
                'type' => $request->sizeSlug,
                'image' => $request->version,
                'authorized_keys' => [Storage::disk('cloudProviderSSHKeys')->get($cloudProvider->key . '.pub')],
                'root_pass' => $request->linode_root_password
            ];

            $linodeInstance = Client::linode("linode/instances", "POST", $cloudProvider->access_key, json_encode($requestData));

            if (isset($linodeInstance['error'])) {
                // Error response
               $message = isset($linodeInstance['message']) ? $linodeInstance['message'] : "Error occurred while creating linode instance!";
                throw new \Exception($message);
            }

            $linodeInstance = json_decode($linodeInstance);

            $instanceId = $linodeInstance->id;

            // Return the instance ID or any other relevant data
            return $instanceId;
        } catch (\Exception $e) {
            report($e);
            // Error response
            $message = $e->getMessage() ? $e->getMessage() : "Error occurred while creating linode instance!";
            throw new \Exception($message);
        }
    }

    /**
     * Handle the creation of a Hetzner instance using the provided cloud provider details.
     *
     * @param  mixed  $cloudProvider An object or array containing cloud provider details.
     * @param  \Illuminate\Http\Request  $request The HTTP request containing instance details.
     * @param  string  $sshKey The SSH key for instance access.
     * @param  string  $keyName The name of the SSH key.
     * @param  string  $serverKeyName The key name used for the server.
     * @param  string  $instanceName The name to assign to the Linode instance.
     * @return void
     */
    private function handleHetznerInstanceCreation($cloudProvider, $request, $sshKey, $keyName, $serverKeyName, $instanceName)
    {
        // Get the provider SSH key
        $providerSshKey = $cloudProvider->sshKeys()->first();

        // If provider SSH key doesn't exist, create it
        if ($providerSshKey == null) {
            $sshKeyData = Client::storeServerInstanceSshKey($sshKey, $cloudProvider, $keyName);
            if (isset($sshKeyData['error'])) {
                // Error response
                throw new \Exception($sshKeyData['message']);
            }
            $sshKeyData = json_decode($sshKeyData);

            // Create SSH key detail
            $providerSshKey = $cloudProvider->sshKeys()->create([
                "name" => $keyName,
                "ssh_key_id" => $sshKeyData->ssh_key->id,
                "key" => $serverKeyName
            ]);

        } else {
            $sshKeyData = Client::hetzner("ssh_keys/$providerSshKey->ssh_key_id", "GET", $cloudProvider->access_key);

            if (isset($sshKeyData['error'])) {
                // Store SSH key in provider account
                $sshKeyData = Client::storeServerInstanceSshKey($sshKey, $cloudProvider, $providerSshKey->name);
                if (isset($sshKeyData['error'])) {
                    // Error response
                    throw new \Exception($sshKeyData['message']);
                }

                $sshKeyData = json_decode($sshKeyData);
                $providerSshKey->ssh_key_id = $sshKeyData->ssh_key->id;
                $providerSshKey->save();
            }
        }

        // Create instance in Hetzner
        try {
            $requestData = [
                'name' => $instanceName,
                'location' => $request->region,
                'server_type' => $request->sizeSlug,
                'image' => $request->version,
                'ssh_keys' => [(int)$providerSshKey->ssh_key_id],
            ];

            $hetznerInstance = Client::hetzner("servers", "POST", $cloudProvider->access_key, json_encode($requestData));

            if (isset($hetznerInstance['error'])) {
                // Error response
                $message = isset($hetznerInstance['message']) ? $hetznerInstance['message'] : "Error occurred while creating hetzner instance!"; 
                throw new \Exception($message);
            }

            $hetznerInstance = json_decode($hetznerInstance);
            $instanceId = $hetznerInstance->server->id;

            // Return the instance ID or any other relevant data
            return $instanceId;
        } catch (\Exception $e) {
            report($e);
            // Error response
            $message = $e->getMessage() ? $e->getMessage() : "Error occurred while creating hetzner instance!";
            throw new \Exception($message);
        }
    }

    /**
     * Handle the creation of a Vultr instance using the provided cloud provider details.
     *
     * @param  mixed  $cloudProvider An object or array containing cloud provider details.
     * @param  \Illuminate\Http\Request  $request The HTTP request containing instance details.
     * @param  string  $sshKey The SSH key for instance access.
     * @param  string  $keyName The name of the SSH key.
     * @param  string  $serverKeyName The key name used for the server.
     * @param  string  $instanceName The name to assign to the Linode instance.
     * @return void
     */
    private function handleVultrInstanceCreation($cloudProvider, $request, $sshKey, $keyName, $serverKeyName, $instanceName)
    {
        // Get the provider SSH key
        $providerSshKey = $cloudProvider->sshKeys()->first();

        // If provider SSH key doesn't exist, create it
        if ($providerSshKey == null) {
            $sshKeyData = Client::storeServerInstanceSshKey($sshKey, $cloudProvider, $keyName);

            if (isset($sshKeyData['error'])) {
                // Error response
                throw new \Exception($sshKeyData['message']);
            }
            $sshKeyData = json_decode($sshKeyData);

            // Create SSH key detail
            $providerSshKey = $cloudProvider->sshKeys()->create([
                "name" => $keyName,
                "ssh_key_id" => $sshKeyData->ssh_key->id,
                "key" => $serverKeyName
            ]);

        } else {
            // Check SSH key in provider account
            $sshKeyData = Client::vultr("ssh-keys/$providerSshKey->ssh_key_id", "GET", $cloudProvider->access_key);

            if (isset($sshKeyData['error'])) {
                $sshKeyData = Client::storeServerInstanceSshKey($sshKey, $cloudProvider, $providerSshKey->name);

                if (isset($sshKeyData['error'])) {
                    // Error response
                    throw new \Exception($sshKeyData['message']);
                }

                $sshKeyData = json_decode($sshKeyData);
                $providerSshKey->ssh_key_id = $sshKeyData->ssh_key->id;
                $providerSshKey->save();
            }
        }

        // Create instance in Vultr
        try {
            // Vultr numbers its systems: one not known here is found by its name.
            if ($request->version === null) {
                $systems = json_decode((string) Client::vultr('os?per_page=500', 'GET', $cloudProvider->access_key), true)['os'] ?? [];
                $request->version = collect($systems)->first(fn ($os) => str_starts_with($os['name'] ?? '', 'Ubuntu 26.04') && ($os['arch'] ?? '') === 'x64')['id']
                    ?? throw new \Exception('Vultr does not offer Ubuntu 26.04 yet. Please choose another version.');
            }

            $requestData = [
                'hostname' => $instanceName,
                'region' => $request->region,
                'plan' => $request->sizeSlug,
                'os_id' => $request->version,
                'label' => $instanceName,
                'sshkey_id' => [$providerSshKey->ssh_key_id],
                'backups' => "disabled"
            ];

            $vultrInstance = Client::vultr("instances", "POST", $cloudProvider->access_key, json_encode($requestData));

            if (isset($vultrInstance['error'])) {
                // Error response
                $message = isset($vultrInstance['message']) ? $vultrInstance['message'] : "Error occurred while creating vultr instance!";
                throw new \Exception($message);
            }

            $vultrInstance = json_decode($vultrInstance);
            $instanceId = $vultrInstance->instance->id;

            // Return the instance ID or any other relevant data
            return $instanceId;
        } catch (\Exception $e) {
            report($e);
            // Error response
            $message = $e->getMessage() ? $e->getMessage() : "Error occurred while creating vultr instance!";
            throw new \Exception($message);
        }
    }

    /**
     * Display the specified server.
     *
     * @param  \App\Models\Server\Server  $server
     * @return \Illuminate\Http\Response
     */
    public function show(Server $server)
    {
        try {
            return response()->json($this->serverRepository->getServer($server) + ['page' => app(ServerPage::class)->of($server)]);
        } catch (Exception $e) {
            // Log the exception
            report($e);
            
            // Return a response with an error message
            return response()->json(['message' => "The server could not be loaded. Please try again."], 500);
        }
    }

    /**
     * Remove the specified server from storage.
     *
     * @param  \App\Models\Server\Server  $server
     * @return \Illuminate\Http\Response
     */
    public function destroy(Server $server)
    {
        // The machine is in the middle of it.
        if (ServerUpgrade::isRunningFor($server)) {
            return response()->json(['message' => 'This server is being upgraded now. Please delete it when the upgrade is over.'], 409);
        }

        try {
            // Retrieve the authenticated user
            $user = auth()->user();

            // Deleting the server
            app(ServerRemoval::class)->remove($server, RemovalReason::CUSTOMER);

            // Create activity
            ActivityLog::customer($user, 'Server', 'Delete', LogLine::of('Server :server deleted.', ['server' => ActivityLog::server($server)]));
            
            // Return a success response
            return response()->json(['message' => 'The server is deleted.'], 200);
        } catch (CentralException $e) {
            return response()->json(['message' => $e->getMessage()], 500);
        } catch (Exception $e) {
            // Log the exception
            report($e);
            
            // Return an error response
            return response()->json(['message' => "The server could not be deleted. Please try again."], 500);
        }
    }

    /** Asks a disconnected server again. */
    public function serverReconnect(Server $server, CentralApi $api, CentralServers $central)
    {
        if (! ServerCreation::isFinished($server)) {
            return response()->json(['message' => 'This server is not ready yet.'], 500);
        }

        try {
            if (! $api->isReachable($central->idOf($server))) {
                return response()->json(['message' => 'The server does not answer. Please check that it is running.'], 500);
            }
        } catch (CentralException $e) {
            return response()->json(['message' => $e->getMessage()], 500);
        }
        $server->update(['agent_status' => '1']);

        return response()->json(['message' => 'The server is connected again.'], 200);
    }

    /** How far a new server is; its page asks every few seconds. Never deletes anything. */
    public function serverUpdate(Server $server, ServerCreation $creation, InstallSteps $steps)
    {
        try {
            $progress = $creation->refresh($server);
        } catch (CentralException $e) {
            // The installation goes on; only the question failed.
            $progress = ['label' => 'Checking the progress', 'percentage' => 5];
        }
        $server->refresh();
        $failed = ServerCreation::hasFailed($server);

        return response()->json(['response' => [
            'status' => match (true) {
                $failed => 'failed',
                ServerCreation::isFinished($server) => 'completed',
                default => 'installing',
            },
            'label' => $failed ? ($server->metas()->where('name', 'error_message')->value('value') ?? 'The server could not be created.') : $progress['label'],
            'configurationInPercentage' => $progress['percentage'],
            'steps' => $steps->of($server),
            'started_at' => now()->parse($server->getRawOriginal('created_at'))->toIso8601String(),
            'server' => $server->only(['id', 'name', 'ip', 'provider_name', 'version', 'web_server', 'agent_status']),
        ]]);
    }
}
