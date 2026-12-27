<?php

trait SpeedTestHomepageItem
{
	public function speedTestSettingsArray($infoOnly = false)
	{
		$homepageInformation = [
			'name' => 'Speedtest',
			'enabled' => true,
			'image' => 'plugins/images/tabs/speedtest-icon.png',
			'category' => 'Monitor',
			'settingsArray' => __FUNCTION__
		];
		if ($infoOnly) {
			return $homepageInformation;
		}
		$homepageSettings = [
			'debug' => true,
			'settings' => [
				'Enable' => [
					$this->settingsOption('html', null, ['override' => 6, 'label' => 'Info', 'html' => '<p>This homepage item requires <a href="https://github.com/alexjustesen/speedtest-tracker" target="_blank" rel="noreferrer noopener">Speedtest Tracker <i class="fa fa-external-link" aria-hidden="true"></i></a> or <a href="https://github.com/henrywhitaker3/Speedtest-Tracker" target="_blank" rel="noreferrer noopener">Speedtest-Tracker <i class="fa fa-external-link" aria-hidden="true"></i></a> to be running on your network.</p><p>For Speedtest Tracker, add an API token with the Read Results ability. Without a token the legacy endpoint is used, which is deprecated and will be removed. See <a href="https://docs.speedtest-tracker.dev/api/deprecations" target="_blank" rel="noreferrer noopener">Deprecations <i class="fa fa-external-link" aria-hidden="true"></i></a>.</p>']),
					$this->settingsOption('enable', 'homepageSpeedtestEnabled'),
					$this->settingsOption('auth', 'homepageSpeedtestAuth'),
				],
				'Connection' => [
					$this->settingsOption('url', 'speedtestURL'),
					$this->settingsOption('token', 'speedtestToken', ['help' => 'Speedtest Tracker API token with the Read Results ability. Leave blank to use the legacy endpoint.']),
					$this->settingsOption('disable-cert-check', 'speedtestDisableCertCheck'),
					$this->settingsOption('use-custom-certificate', 'speedtestUseCustomCertificate'),
				],
				'Options' => [
					$this->settingsOption('title', 'speedtestHeader'),
					$this->settingsOption('toggle-title', 'speedtestHeaderToggle'),
				],
			]
		];
		return array_merge($homepageInformation, $homepageSettings);
	}

	public function speedTestHomepagePermissions($key = null)
	{
		$permissions = [
			'main' => [
				'enabled' => [
					'homepageSpeedtestEnabled'
				],
				'auth' => [
					'homepageSpeedtestAuth'
				],
				'not_empty' => [
					'speedtestURL'
				]
			]
		];
		return $this->homepageCheckKeyPermissions($key, $permissions);
	}

	public function homepageOrderSpeedtest()
	{
		if ($this->homepageItemPermissions($this->speedTestHomepagePermissions('main'))) {
			return '
				<div id="' . __FUNCTION__ . '">
					<div class="white-box homepage-loading-box"><h2 class="text-center" lang="en">Loading Speedtest...</h2></div>
					<script>
						// Speedtest
						homepageSpeedtest("' . $this->config['homepageSpeedtestRefresh'] . '");
						// End Speedtest
					</script>
				</div>
				';
		}
	}

	public function getSpeedtestHomepageData()
	{
		if (!$this->homepageItemPermissions($this->speedTestHomepagePermissions('main'), true)) {
			return false;
		}
		$api = [];
		$url = $this->qualifyURL($this->config['speedtestURL']);
		$options = $this->requestOptions($url, null, $this->config['speedtestDisableCertCheck'], $this->config['speedtestUseCustomCertificate']);
		$token = $this->config['speedtestToken'] ?? '';
		$headers = [];
		if (!empty($token)) {
			$dataUrl = $url . '/api/v1/results/latest?filter[status]=completed';
			$headers = [
				'Accept' => 'application/json',
				'Authorization' => 'Bearer ' . $token,
			];
		} else {
			$dataUrl = $url . '/api/speedtest/latest';
		}
		try {
			$response = Requests::get($dataUrl, $headers, $options);
			if ($response->success) {
				$json = json_decode($response->body, true);
				$api['data'] = [
					'current' => !empty($token) ? $this->speedtestCurrentFromV1($json['data']) : $json['data'],
				];
				$keys = [
					'average',
					'max',
					'maximum',
					'minimum'
				];
				foreach ($keys as $key) {
					if (array_key_exists($key, $json)) {
						if ($key == 'max') {
							$api['data']['maximum'] = $json[$key];
						} else {
							$api['data'][$key] = $json[$key];
						}
					}
				}
				$api['options'] = [
					'title' => $this->config['speedtestHeader'],
					'titleToggle' => $this->config['speedtestHeaderToggle'],
				];
			} else {
				$this->setAPIResponse('error', 'SpeedTest connection error', 409);
				return false;
			}
		} catch (Requests_Exception $e) {
			$this->setLoggerChannel('Speedtest')->error($e);
			$this->setResponse(500, $e->getMessage());
			return false;
		};
		$api = isset($api) ? $api : false;
		$this->setAPIResponse('success', null, 200, $api);
		return $api;
	}

	/**
	 * Speedtest Tracker's v1 API returns speeds in bytes per second, the homepage item shows Mbit/s.
	 */
	public function speedtestCurrentFromV1($result)
	{
		$toMbits = function ($bytesPerSecond) {
			return is_numeric($bytesPerSecond) ? round($bytesPerSecond * 8 / 1000000, 2) : null;
		};
		return [
			'id' => $result['id'] ?? null,
			'ping' => $result['ping'] ?? null,
			'download' => $toMbits($result['download'] ?? null),
			'upload' => $toMbits($result['upload'] ?? null),
			'created_at' => $result['created_at'] ?? null,
		];
	}
}