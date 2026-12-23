<?php

namespace App\Services;

use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\MqttClient;
use PhpMqtt\Client\Repositories\MemoryRepository;
use RuntimeException;

class AquaCrabMqtt
{
    public function hasMutualTlsConfiguration(): bool
    {
        return (bool) config('services.aquacrab.mqtt_tls') &&
            filled(config('services.aquacrab.mqtt_ca_file')) &&
            filled(config('services.aquacrab.mqtt_client_cert')) &&
            filled(config('services.aquacrab.mqtt_client_key'));
    }

    public function connect(?MemoryRepository $repository = null): MqttClient
    {
        if (app()->isProduction() && ! $this->hasMutualTlsConfiguration()) {
            throw new RuntimeException('MQTT production requires a trusted CA and a client certificate with its private key.');
        }

        $mqtt = new MqttClient(
            (string) config('services.aquacrab.mqtt_host'),
            (int) config('services.aquacrab.mqtt_port'),
            null,
            MqttClient::MQTT_3_1_1,
            $repository,
        );

        $username = config('services.aquacrab.mqtt_username');
        $settings = (new ConnectionSettings)
            ->setUsername(filled($username) ? $username : null)
            ->setPassword(filled($username) ? config('services.aquacrab.mqtt_password') : null)
            ->setUseTls((bool) config('services.aquacrab.mqtt_tls'))
            ->setTlsCertificateAuthorityFile(config('services.aquacrab.mqtt_ca_file'))
            ->setTlsClientCertificateFile(config('services.aquacrab.mqtt_client_cert'))
            ->setTlsClientCertificateKeyFile(config('services.aquacrab.mqtt_client_key'))
            ->setTlsClientCertificateKeyPassphrase(config('services.aquacrab.mqtt_client_key_passphrase'))
            ->setTlsVerifyPeer(true)
            ->setTlsVerifyPeerName(true)
            ->setTlsSelfSignedAllowed(false)
            ->setConnectTimeout(3)
            ->setSocketTimeout(3)
            ->setKeepAliveInterval(15);

        $mqtt->connect($settings, true);

        return $mqtt;
    }

    public function publish(string $topic, array $payload, int $qos): void
    {
        $message = json_encode($payload, JSON_THROW_ON_ERROR);
        $repository = new MemoryRepository;
        $mqtt = $this->connect($repository);

        try {
            $mqtt->publish($topic, $message, $qos, false);
            $mqtt->loop(true, true, 3);
            if ($repository->countPendingOutgoingMessages() !== 0) {
                throw new RuntimeException('MQTT acknowledgment timeout.');
            }
        } finally {
            if ($mqtt->isConnected()) {
                $mqtt->disconnect();
            }
        }
    }
}
