<?php

namespace App\Jobs\Server;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\Server\Server;
use App\Enums\CloudProvider as CloudProviderEnum;
use App\Http\Utilities\Client;
use App\Services\Central\CentralApi;
use App\Services\Central\CentralException;
use App\Services\Server\CentralServers;
use App\Services\Server\InstallSteps;
use App\Services\Server\ServerCreation;
use Aws\Exception\AwsException;

class InstanceDetail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** The web server chosen here => ServerAvatar's stack. */
    public const STACKS = ['nginx' => 'lemp', 'apache2' => 'lamp', 'openlitespeed' => 'ols', 'mern' => 'mern', 'docker' => 'docker'];

    public int $tries = 10;

    protected $server;

    /**
     * Create a new job instance.
     */
    public function __construct(Server $server)
    {
        $this->server = $server;
    }

    /**
     * Execute the job.
     */
    public function handle(CentralApi $api, CentralServers $central, ServerCreation $creation): void
    {
        $server = $this->server;
        // Already in ServerAvatar, or ended: a second run makes nothing twice.
        if ($server->sa_id_updated || ServerCreation::isFinished($server) || ServerCreation::hasFailed($server)) {
            return;
        }
        $serverInstance = $server->serverInstance;
        $cloudProvider = $serverInstance?->cloudProvider;
        if (! $cloudProvider) {
            $creation->failed($server, 'The cloud provider of this server is gone.');

            return;
        }

        try {
            if($cloudProvider->provider == CloudProviderEnum::LIGHTSAIL()) {
                $client = Client::lightsail($cloudProvider->access_key, $cloudProvider->access_secret, $serverInstance->region);
                \Log::info("Server instance details.");
                try {
                    // Get instance detail
                    $getInstance = $client->getInstance(["instanceName" => $serverInstance->name]);
                    $getInstance = collect($getInstance["instance"]);
                    // Instance detail
                    $instanceId = null;
                    $ipv4Address = $getInstance["publicIpAddress"];
                    $cpuCout = isset($getInstance["hardware"]["cpuCount"])?$getInstance["hardware"]["cpuCount"]:0;
                    $diskSize = isset($getInstance["hardware"]["disks"][0]["sizeInGb"])?$getInstance["hardware"]["disks"][0]["sizeInGb"]:0;
                    $ramMemory = isset($getInstance["hardware"]["ramSizeInGb"])?$getInstance["hardware"]["ramSizeInGb"]*1024:0;
                    $transferMonthly = isset($getInstance["networking"]["monthlyTransfer"]["gbPerMonthAllocated"])?$getInstance["networking"]["monthlyTransfer"]["gbPerMonthAllocated"]:0;

                    // Create Firewall ruleserverInstance
                    $client->putInstancePublicPorts([
                        'instanceName'=>$serverInstance->name, 
                        "portInfos"=> [
                            ["fromPort"=>22,"toPort" => 22, "protocol" => "tcp"],
                            ["fromPort" => 80,"toPort" => 80, "protocol" => "tcp"],
                            ["fromPort"=>443,"toPort" => 443, "protocol" => "tcp"],
                            ["fromPort"=>43210,"toPort"=>43210, "protocol" => "tcp"]
                        ]
                    ]);
                } catch (AwsException $aws) {
                    throw new \RuntimeException($aws->getAwsErrorMessage());
                }
            } else if($cloudProvider->provider == CloudProviderEnum::DIGITALOCEAN()) {
                $dropletDetail = Client::digitalOcean("droplets/{$serverInstance->instance_id}", "GET", $cloudProvider->access_key);

                if(isset($dropletDetail['error'])) {
                    throw new \RuntimeException($dropletDetail['message'] ?? 'The cloud provider did not give the details of the new server.');
                }

                $dropletDetail = json_decode($dropletDetail);
                $cpuCout = $dropletDetail->droplet->vcpus;
                $diskSize = $dropletDetail->droplet->disk;
                $ramMemory = $dropletDetail->droplet->memory;
                $ipv4Address = $dropletDetail->droplet->networks->v4[0]->ip_address;
            } else if($cloudProvider->provider == CloudProviderEnum::VULTR()) {
                $instanceDetail = Client::vultr("instances/{$serverInstance->instance_id}", "GET", $cloudProvider->access_key);

                if(isset($instanceDetail['error'])) {
                    throw new \RuntimeException($instanceDetail['message'] ?? 'The cloud provider did not give the details of the new server.');
                }

                $instanceDetail = json_decode($instanceDetail);
                $cpuCout = $instanceDetail->instance->vcpu_count;
                $diskSize = $instanceDetail->instance->disk;
                $ramMemory = $instanceDetail->instance->ram;
                $ipv4Address = $instanceDetail->instance->main_ip;
            } else if ($cloudProvider->provider == CloudProviderEnum::LINODE()) {
                $instanceDetail = Client::linode("linode/instances/{$serverInstance->instance_id}", "GET", $cloudProvider->access_key);

                if(isset($instanceDetail['error'])) {
                    throw new \RuntimeException($instanceDetail['message'] ?? 'The cloud provider did not give the details of the new server.');
                }

                $instanceDetail = json_decode($instanceDetail);
                $cpuCout = $instanceDetail->specs->vcpus;
                $diskSize = $instanceDetail->specs->disk/1024;
                $ramMemory = $instanceDetail->specs->memory;
                $ipv4Address = $instanceDetail->ipv4[0];
            } else if ($cloudProvider->provider == CloudProviderEnum::HETZNER()) {
                $instanceDetail = Client::hetzner("servers/{$serverInstance->instance_id}", "GET", $cloudProvider->access_key);

                if(isset($instanceDetail['error'])) {
                    throw new \RuntimeException($instanceDetail['message'] ?? 'The cloud provider did not give the details of the new server.');
                }

                $instanceDetail = json_decode($instanceDetail);
                $cpuCout = $instanceDetail->server->server_type->cores;
                $diskSize = $instanceDetail->server->server_type->disk;
                $ramMemory = $instanceDetail->server->server_type->memory*1024;
                $ipv4Address = $instanceDetail->server->public_net->ipv4->ip;
            } else {
                throw new \RuntimeException("Something went wrong. Please try again.");
            }

            $serverInstance->ip = $ipv4Address;
            $serverInstance->cpu = $cpuCout;
            $serverInstance->disk_size = $diskSize;
            $serverInstance->memory = $ramMemory;
            $serverInstance->status = 1;
            $serverInstance->save();

            $server->ip = $ipv4Address;
            $server->save();
            
            // In ServerAvatar: the server and the command that installs it.
            app(InstallSteps::class)->reached($server, InstallSteps::CONNECT);
            $added = $api->addServer($server->name, self::STACKS[$server->web_server]);
            $central->link($server, (int) $added['id']);
            $server->metas()->updateOrCreate(['name' => 'install_command'], ['value' => $added['install_command']]);

            InstanceInstall::dispatch($server)->onQueue('instanceInstall')->delay(now()->addSeconds($cloudProvider->provider == CloudProviderEnum::VULTR() ? 120 : 60));

        } catch (CentralException $e) {
            if ($e->isUnavailable() && $this->attempts() < $this->tries) {
                $this->release(60);

                return;
            }
            $creation->failed($server, $e->getMessage());
        } catch (\Exception $e) {
            report($e);
            $creation->failed($server, $e->getMessage());
        }
    }

    /** Killed or crashed too often: without this the server stays "Creating" and its machine runs on. */
    public function failed(?\Throwable $e): void
    {
        app(ServerCreation::class)->jobEnded($this->server);
    }
}
