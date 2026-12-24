<?php

namespace App\Http\Utilities;
use Aws\Lightsail\LightsailClient;
use Storage;
use App\Enums\CloudProvider as CloudProviderEnum;

class Client {

    // Amazon lightsail driver
    public static function lightsail($key, $secret, $region)
    {
        return new LightsailClient([
            'version' => 'latest',
            'region' => $region,
            'credentials' => array(
                'key' => $key,
                'secret' => $secret
            )
        ]);
    }

    // Linode Client
    public static function linode($endpoint, $method, $token, $requestData = null)
    {
        try {
            // GuzzleHttp
            $client = new \GuzzleHttp\Client(['verify'=>false,'headers' => ['Authorization' =>  "Bearer ".$token, 'content-type' => 'application/json']]);
            $response = $client->request($method, "https://api.linode.com/v4/".$endpoint,[
                'connect_timeout' => 300,
                'body' =>  $requestData,
            ]);

            if($response->getStatusCode() == 200 || $response->getStatusCode() == 201 || $response->getStatusCode() == 202) {
                return (string)$response->getBody();
            } else {
                return ["error" => true, "body" => (string)$response->getBody()];
            }
        } catch (\GuzzleHttp\Exception\ConnectException $ex) {
            // Error response
            return ["error" => true, "message" => "Something went really wrong while creating instance in linode!"];
        } catch (\GuzzleHttp\Exception\ClientException $e) {
            $exception = (string)$e->getResponse()->getBody();
            $exception = json_decode($exception);
            report($e);
           
            if(isset($exception->errors) && isset($exception->errors[0]->reason)) {
                return ["error" => true, "message" => $exception->errors[0]->reason];
            } else {
                return ["error" => true, "message" => "Something went really wrong!"];
            }
        } catch(\Exception $e){
            $exception = (string)$e->getResponse()->getBody();
            $exception = json_decode($exception);
            report($e);

            if(isset($exception->errors) && isset($exception->errors[0]->reason)) {
                return ["error" => true, "message" => $exception->errors[0]->reason];
            } else {
                return ["error" => true, "message" => "Something went really wrong!"];
            }
        }
    }

    // hetzner Client
    public static function hetzner($endpoint, $method, $token, $requestData = null)
    {
        try {
            // GuzzleHttp
            $client = new \GuzzleHttp\Client(['verify'=>false,'headers' => ['Authorization' =>  "Bearer ".$token, 'content-type' => 'application/json']]);
            $response = $client->request($method, "https://api.hetzner.cloud/v1/".$endpoint,[
                'connect_timeout' => 300,
                'body' =>  $requestData,
            ]);

            if($response->getStatusCode() == 200 || $response->getStatusCode() == 201 || $response->getStatusCode() == 202) {
                return (string)$response->getBody();
            } else {
                return ["error" => true, "message" => (string)$response->getBody()];
            }
        } catch (\GuzzleHttp\Exception\ConnectException $ex) {
            // Error response
            return ["error" => true, "message" => "Something went really wrong while creating instance in hetzner!"];
        } catch (\GuzzleHttp\Exception\ClientException $e) {
            $exception = (string)$e->getResponse()->getBody();
            $exception = json_decode($exception);
            report($e);

            return ["error" => true, "message" => $exception->error->message];
        } catch(\Exception $e){
            report($e);
            return ["error" => true, "message" => "Something went really wrong!"];
        }
    }

    // Vultr Client
    public static function vultr($endpoint, $method, $token, $requestData = null)
    {
        try {
            // GuzzleHttp
            $client = new \GuzzleHttp\Client(['verify'=>false,'headers' => ['Authorization' =>  "Bearer ".$token, 'content-type' => 'application/json']]);
            $response = $client->request($method, "https://api.vultr.com/v2/".$endpoint,[
                'connect_timeout' => 300,
                'body' =>  $requestData,
            ]);

            if($response->getStatusCode() == 200 || $response->getStatusCode() == 201 || $response->getStatusCode() == 202) {
                return (string)$response->getBody();
            } else {
                return ["error" => true, "body" => (string)$response->getBody()];
            }
        } catch (\GuzzleHttp\Exception\ConnectException $ex) {
            // Error response
            return ["error" => true, "message" => "Something went really wrong while creating instance in Vultr!"];
        } catch (\GuzzleHttp\Exception\ClientException $e) {
            $exception = (string)$e->getResponse()->getBody();
            $exception = json_decode($exception);
            report($e);

            return ["error" => true, "message" => $exception->error];
        } catch(\Exception $e){
            report($e);
            return ["error" => true, "message" => "Something went really wrong!"]; 
        }
    }

    //digital ocean
    public static function digitalOcean($endpoint, $method, $token, $requestData = null)
    {
        try {
            // GuzzleHttp
            $client = new \GuzzleHttp\Client(['verify'=>false,'headers' => ['Authorization' =>  "Bearer ".$token, 'content-type' => 'application/json']]);
            $response = $client->request($method, "https://api.digitalocean.com/v2/".$endpoint,[
                'connect_timeout' => 300,
                'body' =>  $requestData,
            ]);

            if($response->getStatusCode() == 200 || $response->getStatusCode() == 201 || $response->getStatusCode() == 202 || $response->getStatusCode() == 204) {
                return (string)$response->getBody();
            } else {
                return ["error" => true, "body" => (string)$response->getBody()];
            }
        } catch (\GuzzleHttp\Exception\ConnectException $ex) {
            // Error response
            return ["error" => true, "message" => "Something went really wrong while creating droplet in DigitalOcean!"];
        } catch (\GuzzleHttp\Exception\ClientException $e) {
            $exception = (string)$e->getResponse()->getBody();
            $exception = json_decode($exception);
            report($e);

            return ["error" => true, "message" => $exception->message];
        } catch(\Exception $e){
            $exception = (string)$e->getResponse()->getBody();
            $exception = json_decode($exception);
            report($e);

            return ["error" => true, "message" => $exception->message];
        }
    }

    // store ssh key
    public static function storeServerInstanceSshKey($key, $cloudProvider, $keyName, $region = null)
    {
        try {
            $publicKey = Storage::disk('cloudProviderSSHKeys')->get($key.'.pub');

            if($cloudProvider->provider == CloudProviderEnum::LIGHTSAIL()) {

                try {
                    $client = self::lightsail($cloudProvider->access_key, $cloudProvider->access_secret, $region);

                    return $client->importKeyPair([
                        "keyPairName" =>  $keyName,
                        "publicKeyBase64" => $publicKey
                    ]);
                } catch(\Aws\Exception\AwsException $aws) {
                    return ["error" => true, "message" => $aws->getAwsErrorMessage()];
                }

            } else if($cloudProvider->provider == CloudProviderEnum::DIGITALOCEAN()) {

                $requestData = ['name' => $keyName, 'public_key' => $publicKey];
                return self::digitalOcean("account/keys", "POST", $cloudProvider->access_key, json_encode($requestData));

            } else if($cloudProvider->provider == CloudProviderEnum::LINODE()) {

                $requestData = ['label' => $keyName, 'ssh_key' => $publicKey];
                return self::linode("profile/sshkeys", "POST", $cloudProvider->access_key, json_encode($requestData));
                        
            } else if($cloudProvider->provider == CloudProviderEnum::HETZNER()) {

                $requestData = ['name' => $keyName, 'public_key' => $publicKey];
                return self::hetzner("ssh_keys", "POST", $cloudProvider->access_key, json_encode($requestData));

            } else if($cloudProvider->provider == CloudProviderEnum::VULTR()) {

                $requestData = ['name' => $keyName, 'ssh_key' => $publicKey];
                return self::vultr("ssh-keys", "POST", $cloudProvider->access_key, json_encode($requestData));
            }
        } catch(\Exception $e) {
            return ["error" => true, "message" => $e->getMessage()];
        }
    }

    // Delete Server Instance
    public static function deleteServerInstance($serverInstance)
    {
        try {
            $cloudProvider = $serverInstance->cloudProvider;
           
            if($cloudProvider) {
                if($cloudProvider->provider == CloudProviderEnum::LIGHTSAIL()) {
                    try {
                        $client = self::lightsail($cloudProvider->access_key, $cloudProvider->access_secret, $serverInstance->region);
                        $client->deleteInstance([
                            'instanceName' => $serverInstance->name,
                        ]);
                    } catch (Aws\Exception\AwsException $aws) {
                        return true;
                    }
                } else if($cloudProvider->provider == CloudProviderEnum::DIGITALOCEAN()) {
                    try {
                        self::digitalOcean("droplets/{$serverInstance->instance_id}", "delete", $cloudProvider->access_key);
                    } catch (\Exception $e) {
                        return true;
                    }
                } else if($cloudProvider->provider == CloudProviderEnum::LINODE()) {
                    try {
                        self::linode("linode/instances/{$serverInstance->instance_id}", "delete", $cloudProvider->access_key);
                    } catch (\Exception $e) {
                        return true;
                    }
                } else if($cloudProvider->provider == CloudProviderEnum::HETZNER()) {
                    try {
                        self::hetzner("servers/{$serverInstance->instance_id}", "delete", $cloudProvider->access_key);
                    } catch (\Exception $e) {
                        return true;
                    }
                } else if($cloudProvider->provider == CloudProviderEnum::VULTR()) {
                    try {
                        self::vultr("instances/{$serverInstance->instance_id}", "delete", $cloudProvider->access_key);
                    } catch (\Exception $e) {
                        return true;
                    }
                }
            }

            $serverInstance->delete();
            return true;
        } catch(\Exception $e) {
            if($serverInstance) {
                $serverInstance->delete();
            }
            return true;
        }
    }

    public static function cashfree($endpoint, $method, $clientId, $clientSecret, $mode,$requestData = null){
        try {
             // Base URL depending on mode
            $baseUrl = $mode === 'sandbox'
                ? "https://sandbox.cashfree.com/pg/"
                : "https://api.cashfree.com/pg/";

            // Create Guzzle client
            $client = new \GuzzleHttp\Client([
                'verify' => false,
                'headers' => [
                    'x-client-id'     => $clientId,
                    'x-client-secret' => $clientSecret,
                    'x-api-version'   => '2025-01-01',
                    'Content-Type'    => 'application/json',
                ]
            ]);

            $options = ['connect_timeout' => 300];

            // Add body if data is present
            if (!empty($requestData)) {
                $options['body'] = json_encode($requestData);
            }

            // Send request
            $response = $client->request($method, $baseUrl . $endpoint, $options);

            if (in_array($response->getStatusCode(), [200, 201, 202])) {
                return (string)$response->getBody();
            } else {
                return ["error" => true, "message" => (string)$response->getBody()];
            }
        } catch (\GuzzleHttp\Exception\ConnectException $ex) {
            // Error response
            return ["error" => true, "message" => "Something went really wrong!"];
        } catch (\GuzzleHttp\Exception\ClientException $e) {
            $exception = (string)$e->getResponse()->getBody();
            $exception = json_decode($exception);
            report($e);

            return ["error" => true, "message" => $exception->message];
        } catch(\Exception $e){
            report($e);
            return ["error" => true, "message" => "Something went really wrong!"];
        }
    }
}