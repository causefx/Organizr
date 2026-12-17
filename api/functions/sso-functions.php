<?php

trait SSOFunctions
{
	private $overseerrAuthTypeDetected = null;

	public function ssoCookies()
	{
		$cookies = array(
			'myPlexAccessToken' => $_COOKIE['mpt'] ?? false,
			'id_token' => $_COOKIE['Auth'] ?? false,
			'jellyfin_credentials' => $_COOKIE['jellyfin_credentials'] ?? false,
			'komga_token' => $_COOKIE['komga_token'] ?? false
		);
		// Jellyfin cookie
		foreach (array_keys($_COOKIE) as $k => $v) {
			if (strpos($v, 'user-') !== false) {
				$cookiesToAdd = [
					$v => $_COOKIE[$v]
				];
				$cookies = array_merge($cookies, $cookiesToAdd);
			}
		}
		return $cookies;
	}

	public function getSSOList($enabledOnly = false)
	{
		$searchTerm = 'sso';
		$list = array_filter($this->config, function ($k) use ($searchTerm) {
			return stripos($k, $searchTerm) !== false;
		}, ARRAY_FILTER_USE_KEY);
		foreach ($list as $key => $sso) {
			if (stripos(substr($key, 0, 3), $searchTerm) === false) {
				unset($list[$key]);
				continue;
			}
			if (gettype($sso) !== 'boolean') {
				unset($list[$key]);
			}
			if ($enabledOnly) {
				if (!$sso) {
					unset($list[$key]);
				}
			}
		}
		return $list;
	}

	public function getSSOEnabledCount()
	{
		$count = count($this->getSSOList(true));
		return ($count <= 0) ? 1 : $count;
	}

	public function getSSOTimeout()
	{
		return (60000 / $this->getSSOEnabledCount());
	}

	public function getSSOUserFor($app, $userobj)
	{
		$map = array(
			'jellyfin' => 'username',
			'ombi' => 'username',
			'overseerr' => 'email',
			'tautulli' => 'username',
			'petio' => 'username',
			'komga' => 'email'
		);
		return (gettype($userobj) == 'string') ? $userobj : $userobj[$map[$app]];
	}

	public function ssoCheck($userobj, $password, $token = null)
	{
		$this->setCurrentUser(false);
		$this->setLoggerChannel('Authentication', $this->user['username']);
		$this->logger->debug('Starting SSO check function');
		if ($this->config['ssoPlex'] && $token) {
			$this->logger->debug('Setting Plex SSO cookie');
			$this->coookie('set', 'mpt', $token, $this->config['rememberMeDays'], false);
		}
		if ($this->config['ssoOmbi']) {
			$this->logger->debug('Starting Ombi SSO check function');
			$fallback = ($this->config['ombiFallbackUser'] !== '' && $this->config['ombiFallbackPassword'] !== '');
			$ombiToken = $this->getOmbiToken($this->getSSOUserFor('ombi', $userobj), $password, $token, $fallback);
			if ($ombiToken) {
				$this->logger->debug('Setting Ombi SSO cookie');
				$this->coookie('set', 'Auth', $ombiToken, $this->config['rememberMeDays'], false);
			} else {
				$this->logger->debug('No Ombi token received from backend');
			}
		}
		if ($this->config['ssoTautulli'] && $this->qualifyRequest($this->config['ssoTautulliAuth'])) {
			$this->logger->debug('Starting Tautulli SSO check function');
			$tautulliToken = $this->getTautulliToken($this->getSSOUserFor('tautulli', $userobj), $password, $token);
			if ($tautulliToken) {
				foreach ($tautulliToken as $key => $value) {
					$this->logger->debug('Setting Tautulli SSO cookie');
					$this->coookie('set', 'tautulli_token_' . $value['uuid'], $value['token'], $this->config['rememberMeDays'], true, $value['path']);
				}
			} else {
				$this->logger->debug('No Tautulli token received from backend');
			}
		}
		if ($this->config['ssoJellyfin']) {
			$this->logger->debug('Starting Jellyfin SSO check function');
			$jellyfinToken = $this->getJellyfinToken($this->getSSOUserFor('jellyfin', $userobj), $password);
			if ($jellyfinToken) {
				foreach ($jellyfinToken as $k => $v) {
					$this->logger->debug('Setting Jellyfin SSO cookie');
					$this->coookie('set', $k, $v, $this->config['rememberMeDays'], false);
				}
			} else {
				$this->logger->debug('No Jellyfin token received from backend');
			}
		}
		if ($this->config['ssoOverseerr']) {
			$this->logger->debug('Starting Overseerr SSO check function');
			$fallback = ($this->config['overseerrFallbackUser'] !== '' && $this->config['overseerrFallbackPassword'] !== '');
			if (!$token && $this->getOverseerrAuthType() === 'jellyfin') {
				$overseerrToken = $this->getSeerrJellyfinToken($this->getSSOUserFor('jellyfin', $userobj), $password)
					?: ($fallback ? $this->getOverseerrToken($this->config['overseerrFallbackUser'], $this->decrypt($this->config['overseerrFallbackPassword'])) : false);
			} else {
				$overseerrToken = $this->getOverseerrToken($this->getSSOUserFor('overseerr', $userobj), $password, $token, $fallback);
			}
			if ($overseerrToken) {
				$this->logger->debug('Setting Overseerr SSO cookie');
				$this->coookie('set', 'connect.sid', $overseerrToken, $this->config['rememberMeDays'], false);
			} else {
				$this->logger->debug('No Overseerr token received from backend');
			}
		}
		if ($this->config['ssoPetio']) {
			$this->logger->debug('Starting Petio SSO check function');
			$fallback = ($this->config['petioFallbackUser'] !== '' && $this->config['petioFallbackPassword'] !== '');
			$petioToken = $this->getPetioToken($this->getSSOUserFor('petio', $userobj), $password, $token, $fallback);
			if ($petioToken) {
				$this->logger->debug('Setting Petio SSO cookie');
				$this->coookie('set', 'petio_jwt', $petioToken, $this->config['rememberMeDays'], false);
			} else {
				$this->logger->debug('No Petio token received from backend');
			}
		}
		if ($this->config['ssoKomga'] && $this->qualifyRequest($this->config['ssoKomgaAuth'])) {
			$this->logger->debug('Starting Komga SSO check function');
			$fallback = ($this->config['komgaFallbackUser'] !== '' && $this->config['komgaFallbackPassword'] !== '');
			$komga = $this->getKomgaToken($this->getSSOUserFor('komga', $userobj), $password, $fallback);
			if ($komga) {
				$this->logger->debug('Setting Komga SSO cookie');
				$this->coookie('set', 'komga_token', $komga, $this->config['rememberMeDays'], false);
			} else {
				$this->logger->debug('No Komga token received from backend');
			}
		}
		return true;
	}

	public function getKomgaToken($email, $password, $fallback = false)
	{
		$token = null;
		$useMaster = false;
		try {
			if ($password) {
				if ($password == '') {
					$useMaster = true;
				}
			} else {
				$useMaster = true;
			}
			if ($useMaster) {
				if ($this->config['komgaSSOMasterPassword'] !== '') {
					$password = $this->decrypt($this->config['komgaSSOMasterPassword']);
				}
			}
			$credentials = array('auth' => new Requests_Auth_Digest(array($email, $password)));
			$url = $this->qualifyURL($this->config['komgaURL']);
			$options = $this->requestOptions($url, $this->getSSOTimeout(), true, false, $credentials);
			$response = Requests::get($url . '/api/v2/users/me', ['X-Auth-Token' => 'organizrSSO'], $options);
			if ($response->success) {
				if ($response->headers['x-auth-token']) {
					$this->setLoggerChannel('Komga')->info('Grabbed token');
					$token = $response->headers['x-auth-token'];
				} else {
					$this->setLoggerChannel('Komga')->warning('Komga did not return Token');
				}
			} else {
				if ($fallback) {
					$this->setLoggerChannel('Komga')->warning('Komga did not return Token - Will retry using fallback credentials');
				} else {
					$this->setLoggerChannel('Komga')->warning('Komga did not return Token');
				}
			}
		} catch (Requests_Exception $e) {
			$this->setLoggerChannel('Komga')->error($e);
		}
		if ($token) {
			return $token;
		} elseif ($fallback) {
			return $this->getKomgaToken($this->config['komgaFallbackUser'], $this->decrypt($this->config['komgaFallbackPassword']), false);
		} else {
			return false;
		}
	}

	public function jellyfinAuthorizationHeader($deviceId = 'Organizr_SSO', $token = null)
	{
		// Jellyfin 10.11 rejects the legacy X-Emby-Authorization header and api_key query
		// parameter unless EnableLegacyAuthorization is on, so always use Authorization.
		$header = 'MediaBrowser Client="Organizr Jellyfin Tab", Device="Organizr_PHP", DeviceId="' . $deviceId . '", Version="1.0"';
		return $token ? $header . ', Token="' . $token . '"' : $header;
	}

	public function jellyfinApiHeaders()
	{
		return [
			'Authorization' => $this->jellyfinAuthorizationHeader('Organizr', $this->config['jellyfinToken']),
			'Accept' => 'application/json',
		];
	}

	public function buildJellyfinSSOCookies($auth, $ssoUrl)
	{
		$key = 'user-' . $auth['User']['Id'] . '-' . $auth['ServerId'];
		return [
			$key => json_encode($auth['User']),
			'jellyfin_credentials' => json_encode([
				'Servers' => [[
					'ManualAddress' => $ssoUrl,
					'Id' => $auth['ServerId'],
					'UserId' => $auth['User']['Id'],
					'AccessToken' => $auth['AccessToken'],
				]],
			], JSON_UNESCAPED_SLASHES),
		];
	}

	/**
	 * Passwordless SSO for OIDC logins: sign the user in to the services that can work without
	 * their password. Jellyfin and Jellyfin-backed Seerr use Quick Connect approved with the
	 * Jellyfin API key.
	 */
	public function ssoCheckOIDC($user, $claims)
	{
		if (!($this->config['jellyfinOIDCQuickConnect'] ?? true)) {
			return true;
		}
		$jellyfin = (bool)$this->config['ssoJellyfin'];
		$seerr = $this->config['ssoOverseerr'] && $this->getOverseerrAuthType() === 'jellyfin';
		if (!$jellyfin && !$seerr) {
			return true;
		}
		$candidates = [];
		foreach (['preferred_username', 'username', 'upn', 'unique_name', 'email', 'name'] as $claim) {
			if (!empty($claims[$claim]) && is_string($claims[$claim])) {
				$candidates[] = $claims[$claim];
			}
		}
		$candidates[] = $user['username'] ?? '';
		$candidates[] = $user['email'] ?? '';
		// Some providers (e.g. Synology SSO) only send the account name; the directory knows the rest
		if (($this->config['authBackend'] ?? '') === 'ldap' && method_exists($this, 'getLDAPUserAliases')) {
			$candidates = array_merge($candidates, $this->getLDAPUserAliases($candidates));
		}
		$match = $this->resolveJellyfinUser($candidates);
		if (!$match) {
			return true;
		}
		if ($jellyfin) {
			$cookies = $this->getJellyfinTokenViaQuickConnect($match);
			foreach ($cookies ?: [] as $k => $v) {
				$this->coookie('set', $k, $v, $this->config['rememberMeDays'], false);
			}
		}
		if ($seerr) {
			$session = $this->getSeerrTokenViaQuickConnect($match);
			if ($session) {
				$this->coookie('set', 'connect.sid', $session, $this->config['rememberMeDays'], false);
			}
		}
		return true;
	}

	/**
	 * Find the Jellyfin user matching any of the given names (case-insensitive). Full values are
	 * tried before the part before "@" so UPN/email, sAMAccountName-style and display names all work.
	 */
	public function findJellyfinUser($jellyfinUsers, $candidates)
	{
		$candidates = array_values(array_unique(array_filter(array_map('trim', $candidates))));
		foreach ($candidates as $candidate) {
			if (strpos($candidate, '@') !== false) {
				$candidates[] = strstr($candidate, '@', true);
			}
		}
		foreach ($candidates as $candidate) {
			foreach ($jellyfinUsers as $jellyfinUser) {
				if (!empty($jellyfinUser['Policy']['IsDisabled'])) {
					continue;
				}
				if (strcasecmp($jellyfinUser['Name'] ?? '', $candidate) === 0) {
					return $jellyfinUser;
				}
			}
		}
		return null;
	}

	public function resolveJellyfinUser($candidates)
	{
		$this->setLoggerChannel('JellyFin');
		if (empty($this->config['jellyfinURL']) || empty($this->config['jellyfinToken'])) {
			$this->logger->warning('SSO for OIDC logins needs the Jellyfin API URL and API key (Settings > SSO > Jellyfin)');
			return null;
		}
		try {
			$url = $this->qualifyURL($this->config['jellyfinURL']);
			$response = Requests::get($url . '/Users', $this->jellyfinApiHeaders(), $this->requestOptions($url, $this->getSSOTimeout()));
			if (!$response->success) {
				$this->logger->warning('Could not list Jellyfin users, check the API key', ['status' => $response->status_code]);
				return null;
			}
			$match = $this->findJellyfinUser(json_decode($response->body, true) ?: [], $candidates);
			if (!$match) {
				$this->logger->warning('No Jellyfin user matches this OIDC login', ['tried' => array_values(array_unique(array_filter($candidates)))]);
			}
			return $match;
		} catch (Requests_Exception $e) {
			$this->logger->error($e);
		}
		return null;
	}

	public function approveJellyfinQuickConnect($code, $jellyfinUserId)
	{
		$url = $this->qualifyURL($this->config['jellyfinURL']);
		$response = Requests::post($url . '/QuickConnect/Authorize?' . http_build_query(['code' => $code, 'userId' => $jellyfinUserId]), $this->jellyfinApiHeaders(), '', $this->requestOptions($url, $this->getSSOTimeout()));
		if (!$response->success) {
			$this->setLoggerChannel('JellyFin')->warning('Jellyfin rejected the Quick Connect approval', ['status' => $response->status_code]);
		}
		return $response->success;
	}

	public function getJellyfinTokenViaQuickConnect($match)
	{
		$this->setLoggerChannel('JellyFin');
		try {
			$url = $this->qualifyURL($this->config['jellyfinURL']);
			$ssoUrl = $this->qualifyURL($this->config['jellyfinSSOURL'] ?: $this->config['jellyfinURL']);
			$options = $this->requestOptions($url, $this->getSSOTimeout());
			// One device per user and browser so signing in elsewhere doesn't revoke this session
			$deviceId = 'Organizr_SSO_' . substr(hash('sha256', $match['Id'] . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 16);
			$clientHeaders = [
				'Authorization' => $this->jellyfinAuthorizationHeader($deviceId),
				'Accept' => 'application/json',
				'Content-Type' => 'application/json',
				'X-Forwarded-For' => $this->userIP(),
			];
			$response = Requests::post($url . '/QuickConnect/Initiate', $clientHeaders, '', $options);
			if ($response->status_code == 405) {
				// Jellyfin 10.8 and older use GET
				$response = Requests::get($url . '/QuickConnect/Initiate', $clientHeaders, $options);
			}
			$request = json_decode($response->body, true);
			if (!$response->success || empty($request['Secret']) || empty($request['Code'])) {
				$this->logger->warning('Jellyfin Quick Connect could not be started. Is it enabled under Dashboard > General?', ['status' => $response->status_code]);
				return false;
			}
			if (!$this->approveJellyfinQuickConnect($request['Code'], $match['Id'])) {
				return false;
			}
			$response = Requests::post($url . '/Users/AuthenticateWithQuickConnect', $clientHeaders, json_encode(['Secret' => $request['Secret']]), $options);
			$auth = json_decode($response->body, true);
			if (!$response->success || empty($auth['AccessToken'])) {
				$this->logger->warning('Jellyfin did not return a token for the Quick Connect request', ['status' => $response->status_code]);
				return false;
			}
			$this->logger->info('Grabbed token via Quick Connect', ['jellyfinUser' => $match['Name']]);
			return $this->buildJellyfinSSOCookies($auth, $ssoUrl);
		} catch (Requests_Exception $e) {
			$this->logger->error($e);
		}
		return false;
	}

	/**
	 * Seerr (Overseerr's successor) backed by Jellyfin: Seerr starts a Quick Connect request,
	 * Organizr approves it for the matching Jellyfin user, and Seerr returns its session cookie.
	 */
	public function getSeerrTokenViaQuickConnect($match)
	{
		$this->setLoggerChannel('Seerr');
		try {
			$url = $this->qualifyURL($this->config['overseerrURL']);
			$options = $this->requestOptions($url, $this->getSSOTimeout());
			$headers = ['Content-Type' => 'application/json', 'Accept' => 'application/json', 'X-Forwarded-For' => $this->userIP()];
			$response = Requests::post($url . '/api/v1/auth/jellyfin/quickconnect/initiate', $headers, '{}', $options);
			$request = json_decode($response->body, true);
			if (!$response->success || empty($request['code']) || empty($request['secret'])) {
				$hint = ($response->status_code == 404) ? 'Seerr 3.4 or newer is needed for Quick Connect sign-in' : 'Seerr could not start Quick Connect';
				$this->logger->warning($hint, ['status' => $response->status_code]);
				return false;
			}
			if (!$this->approveJellyfinQuickConnect($request['code'], $match['Id'])) {
				return false;
			}
			$response = Requests::post($url . '/api/v1/auth/jellyfin/quickconnect/authenticate', $headers, json_encode(['secret' => $request['secret']]), $options);
			if ($response->success && isset($response->cookies['connect.sid'])) {
				$this->logger->info('Grabbed Seerr session via Quick Connect', ['jellyfinUser' => $match['Name']]);
				return urldecode($response->cookies['connect.sid']->value);
			}
			$this->logger->warning('Seerr did not return a session for the Quick Connect request', ['status' => $response->status_code]);
		} catch (Requests_Exception $e) {
			$this->logger->error($e);
		}
		return false;
	}

	public function getJellyfinToken($username, $password)
	{
		$token = null;
		try {
			$url = $this->qualifyURL($this->config['jellyfinURL']);
			$ssoUrl = $this->qualifyURL($this->config['jellyfinSSOURL']);
			$headers = array(
				'Authorization' => $this->jellyfinAuthorizationHeader(),
				"Accept" => "application/json",
				"Content-Type" => "application/json",
				"X-Forwarded-For" => $this->userIP()
			);
			$data = array(
				"Username" => $username,
				"Pw" => $password
			);
			$endpoint = '/Users/authenticatebyname';
			$options = $this->requestOptions($url, $this->getSSOTimeout());
			$response = Requests::post($url . $endpoint, $headers, json_encode($data), $options);
			if ($response->success) {
				$token = json_decode($response->body, true);
				$this->setLoggerChannel('JellyFin')->info('Grabbed token');
				return $this->buildJellyfinSSOCookies($token, $ssoUrl);
			} else {
				$this->setLoggerChannel('JellyFin')->warning('JellyFin did not return Token');
			}
		} catch (Requests_Exception $e) {
			$this->setLoggerChannel('Jellyfin')->error($e);
		}
		return false;
	}

	public function getOmbiToken($username, $password, $oAuthToken = null, $fallback = false)
	{
		$token = null;
		try {
			$url = $this->qualifyURL($this->config['ombiURL']);
			$headers = array(
				"Accept" => "application/json",
				"Content-Type" => "application/json",
				"X-Forwarded-For" => $this->userIP()
			);
			$data = array(
				"username" => ($oAuthToken ? "" : $username),
				"password" => ($oAuthToken ? "" : $password),
				"rememberMe" => "true",
				"plexToken" => $oAuthToken
			);
			$endpoint = ($oAuthToken) ? '/api/v1/Token/plextoken' : '/api/v1/Token';
			$options = $this->requestOptions($url, $this->getSSOTimeout());
			$response = Requests::post($url . $endpoint, $headers, json_encode($data), $options);
			if ($response->success) {
				$token = json_decode($response->body, true)['access_token'];
				$this->setLoggerChannel('Ombi')->info('Grabbed token');
			} else {
				if ($fallback) {
					$this->setLoggerChannel('Ombi')->warning('Ombi did not return Token - Will retry using fallback credentials');
				} else {
					$this->setLoggerChannel('Ombi')->warning('Ombi did not return Token');
				}
			}
		} catch (Requests_Exception $e) {
			$this->setLoggerChannel('Ombi')->error($e);
		}
		if ($token) {
			return $token;
		} elseif ($fallback) {
			return $this->getOmbiToken($this->config['ombiFallbackUser'], $this->decrypt($this->config['ombiFallbackPassword']), null, false);
		} else {
			return false;
		}
	}

	public function getTautulliToken($username, $password, $plexToken = null)
	{
		$token = null;
		$tautulliURLList = explode(',', $this->config['tautulliURL']);
		if (count($tautulliURLList) !== 0) {
			foreach ($tautulliURLList as $key => $value) {
				try {
					$url = $this->qualifyURL($value);
					$headers = array(
						"Accept" => "application/json",
						"Content-Type" => "application/x-www-form-urlencoded",
						"User-Agent" => $_SERVER ['HTTP_USER_AGENT'] ?? null,
						"X-Forwarded-For" => $this->userIP()
					);
					$data = array(
						"username" => ($plexToken ? "" : $username),
						"password" => ($plexToken ? "" : $password),
						"token" => $plexToken,
						"remember_me" => 1,
					);
					$options = $this->requestOptions($url, $this->getSSOTimeout());
					$response = Requests::post($url . '/auth/signin', $headers, $data, $options);
					if ($response->success) {
						$qualifiedURL = $this->qualifyURL($url, true);
						$path = ($qualifiedURL['path']) ? $qualifiedURL['path'] : '/';
						$token[$key]['token'] = json_decode($response->body, true)['token'];
						$token[$key]['uuid'] = json_decode($response->body, true)['uuid'];
						$token[$key]['path'] = $path;
						$this->setLoggerChannel('Tautulli')->info('Grabbed token from: ' . $url);
					} else {
						$this->setLoggerChannel('Tautulli')->warning('Error on URL: ' . $url);
					}
				} catch (Requests_Exception $e) {
					$this->setLoggerChannel('Tautulli')->error($e);
				}
			}
		}
		return ($token) ? $token : false;
	}

	/**
	 * How Organizr signs in to Overseerr/Seerr: 'local' (email + password, or Plex token) or
	 * 'jellyfin' (Jellyfin/Emby username + password, Quick Connect for OIDC logins).
	 */
	public function getOverseerrAuthType()
	{
		$type = $this->config['overseerrAuthType'] ?? 'auto';
		if ($type === 'local' || $type === 'jellyfin') {
			return $type;
		}
		if ($this->overseerrAuthTypeDetected !== null) {
			return $this->overseerrAuthTypeDetected;
		}
		$this->overseerrAuthTypeDetected = 'local';
		if (!empty($this->config['overseerrURL'])) {
			try {
				$url = $this->qualifyURL($this->config['overseerrURL']);
				$response = Requests::get($url . '/api/v1/settings/public', ['Accept' => 'application/json'], $this->requestOptions($url, 5000));
				$settings = $response->success ? json_decode($response->body, true) : null;
				// MediaServerType: 1 = Plex, 2 = Jellyfin, 3 = Emby
				if (in_array($settings['mediaServerType'] ?? null, [2, 3], true)) {
					$this->overseerrAuthTypeDetected = 'jellyfin';
				}
			} catch (Requests_Exception $e) {
				$this->setLoggerChannel('Overseerr')->debug('Could not detect the Overseerr/Seerr media server type: ' . $e->getMessage());
			}
		}
		return $this->overseerrAuthTypeDetected;
	}

	public function getSeerrJellyfinToken($username, $password)
	{
		if (!$username || !$password) {
			return false;
		}
		try {
			$url = $this->qualifyURL($this->config['overseerrURL']);
			$headers = ['Content-Type' => 'application/json', 'Accept' => 'application/json', 'X-Forwarded-For' => $this->userIP()];
			$response = Requests::post($url . '/api/v1/auth/jellyfin', $headers, json_encode(['username' => $username, 'password' => $password]), $this->requestOptions($url, $this->getSSOTimeout()));
			if ($response->success && isset($response->cookies['connect.sid'])) {
				$this->setLoggerChannel('Seerr')->info('Grabbed token');
				return urldecode($response->cookies['connect.sid']->value);
			}
			$this->setLoggerChannel('Seerr')->warning('Seerr did not return Token', ['status' => $response->status_code]);
		} catch (Requests_Exception $e) {
			$this->setLoggerChannel('Seerr')->error($e);
		}
		return false;
	}

	public function getOverseerrToken($email, $password, $oAuthToken = null, $fallback = false)
	{
		$token = null;
		try {
			$url = $this->qualifyURL($this->config['overseerrURL']);
			$headers = array(
				"Content-Type" => "application/json",
				"X-Forwarded-For" => $this->userIP()
			);
			$data = array(
				"email" => ($oAuthToken ? "" : $email), // not needed yet
				"password" => ($oAuthToken ? "" : $password), // not needed yet
				"authToken" => $oAuthToken
			);
			$endpoint = ($oAuthToken ? '/api/v1/auth/plex' : '/api/v1/auth/local');
			$options = $this->requestOptions($url, $this->getSSOTimeout());
			$response = Requests::post($url . $endpoint, $headers, json_encode($data), $options);
			if ($response->success) {
				$user = json_decode($response->body, true); // not really needed yet
				$token = $response->cookies['connect.sid']->value;
				$this->setLoggerChannel('Overseerr')->info('Grabbed token');
			} else {
				if ($fallback) {
					$this->setLoggerChannel('Overseerr')->warning('Overseerr did not return Token - Will retry using fallback credentials');
				} else {
					$this->setLoggerChannel('Overseerr')->warning('Overseerr did not return Token');
				}
			}
		} catch (Requests_Exception $e) {
			$this->setLoggerChannel('Overseerr')->error($e);
		}
		if ($token) {
			return urldecode($token);
		} elseif ($fallback) {
			return $this->getOverseerrToken($this->config['overseerrFallbackUser'], $this->decrypt($this->config['overseerrFallbackPassword']), null, false);
		} else {
			return false;
		}
	}

	public function getPetioToken($username, $password, $oAuthToken = null, $fallback = false)
	{
		$token = null;
		try {
			$url = $this->qualifyURL($this->config['petioURL']);
			$headers = array(
				"Content-Type" => "application/json",
				"X-Forwarded-For" => $this->userIP()
			);
			$data = array(
				'user' => [
					'username' => ($oAuthToken ? '' : $username),
					'password' => ($oAuthToken ? '' : $password),
					'type' => 1,
				],
				'authToken' => false,
				'token' => $oAuthToken
			);
			$endpoint = ($oAuthToken) ? '/api/login/plex_login' : '/api/login';
			$options = $this->requestOptions($url, $this->getSSOTimeout());
			$response = Requests::post($url . $endpoint, $headers, json_encode($data), $options);
			if ($response->success) {
				$user = json_decode($response->body, true)['user'];
				$token = json_decode($response->body, true)['token'];
				$this->setLoggerChannel('Petio')->info('Grabbed token');
			} else {
				if ($fallback) {
					$this->setLoggerChannel('Petio')->warning('Petio did not return Token - Will retry using fallback credentials');
				} else {
					$this->setLoggerChannel('Petio')->warning('Petio did not return Token');
				}
			}
		} catch (Requests_Exception $e) {
			$this->setLoggerChannel('Petio')->error($e);
		}
		if ($token) {
			return $token;
		} elseif ($fallback) {
			return $this->getPetioToken($this->config['petioFallbackUser'], $this->decrypt($this->config['petioFallbackPassword']), null, false);
		} else {
			return false;
		}
	}
}
