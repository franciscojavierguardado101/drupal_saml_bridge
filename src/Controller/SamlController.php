<?php

namespace Drupal\drupal_saml_bridge\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\drupal_saml_bridge\Service\SamlService;
use Drupal\drupal_saml_bridge\Service\ResponseValidator;
use Drupal\drupal_saml_bridge\Service\UserProvisioner;
use Drupal\drupal_saml_bridge\Service\SessionManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Drupal\drupal_saml_bridge\Exception\SamlException;

/**
 * Controller for SAML authentication endpoints.
 */
class SamlController extends ControllerBase {

  /**
   * The SAML service.
   *
   * @var \Drupal\drupal_saml_bridge\Service\SamlService
   */
  protected $samlService;

  /**
   * The response validator.
   *
   * @var \Drupal\drupal_saml_bridge\Service\ResponseValidator
   */
  protected $responseValidator;

  /**
   * The user provisioner.
   *
   * @var \Drupal\drupal_saml_bridge\Service\UserProvisioner
   */
  protected $userProvisioner;

  /**
   * The session manager.
   *
   * @var \Drupal\drupal_saml_bridge\Service\SessionManager
   */
  protected $sessionManager;

  /**
   * Constructs a SamlController object.
   *
   * @param \Drupal\drupal_saml_bridge\Service\SamlService $saml_service
   *   The SAML service.
   * @param \Drupal\drupal_saml_bridge\Service\ResponseValidator $response_validator
   *   The response validator.
   * @param \Drupal\drupal_saml_bridge\Service\UserProvisioner $user_provisioner
   *   The user provisioner.
   * @param \Drupal\drupal_saml_bridge\Service\SessionManager $session_manager
   *   The session manager.
   */
  public function __construct(
    SamlService $saml_service,
    ResponseValidator $response_validator,
    UserProvisioner $user_provisioner,
    SessionManager $session_manager
  ) {
    $this->samlService = $saml_service;
    $this->responseValidator = $response_validator;
    $this->userProvisioner = $user_provisioner;
    $this->sessionManager = $session_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('drupal_saml_bridge.saml_service'),
      $container->get('drupal_saml_bridge.response_validator'),
      $container->get('drupal_saml_bridge.user_provisioner'),
      $container->get('drupal_saml_bridge.session_manager')
    );
  }

  /**
   * Initiate SAML login.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request object.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   Redirect to IdP SSO URL.
   */
  public function login(Request $request): RedirectResponse {
    $idp_id = $request->query->get('idp', 'default');

    try {
      // Get IdP configuration.
      $idp_config = $this->config("drupal_saml_bridge.idp.{$idp_id}");
      if (!$idp_config->get('enabled')) {
        throw new SamlException('Identity Provider is not enabled.');
      }

      $sso_url = $idp_config->get('sso_url');
      if (empty($sso_url)) {
        throw new SamlException('SSO URL not configured for this IdP.');
      }

      // Build AuthnRequest.
      $authn_request = $this->samlService->buildAuthnRequest($idp_id);

      // Store relay state.
      $relay_state = $request->query->get('destination', '/');
      $this->sessionManager->setRelayState($relay_state);

      // Redirect to IdP with SAML request.
      $redirect_url = $sso_url . '?SAMLRequest=' . urlencode($authn_request);
      
      if ($relay_state) {
        $redirect_url .= '&RelayState=' . urlencode($relay_state);
      }

      $this->logger('drupal_saml_bridge')->info('Redirecting to IdP @idp for authentication', [
        '@idp' => $idp_id,
      ]);

      return new RedirectResponse($redirect_url);
    }
    catch (\Exception $e) {
      $this->logger('drupal_saml_bridge')->error('SAML login failed: @message', [
        '@message' => $e->getMessage(),
      ]);

      $this->messenger()->addError($this->t('SAML authentication failed. Please try again or contact support.'));
      return new RedirectResponse('/user/login');
    }
  }

  /**
   * Assertion Consumer Service (ACS) endpoint.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request object.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   Redirect after processing SAML response.
   */
  public function assertionConsumerService(Request $request): RedirectResponse {
    try {
      // Get SAML response.
      $saml_response = $request->request->get('SAMLResponse');
      if (empty($saml_response)) {
        throw new SamlException('No SAML response received.');
      }

      $relay_state = $request->request->get('RelayState', '/');

      // Decode and parse response.
      $decoded = base64_decode($saml_response, TRUE);
      if ($decoded === FALSE) {
        throw new SamlException('Invalid base64 encoding in SAML response.');
      }

      $xml = new \DOMDocument();
      $xml->loadXML($decoded);

      // Determine which IdP sent this response.
      $idp_id = $this->determineIdpFromResponse($xml);

      // Validate the response.
      $this->responseValidator->validate($xml, $idp_id);

      // Parse response data.
      $response_data = $this->samlService->parseResponse($saml_response, $idp_id);

      // Provision or update user.
      $account = $this->userProvisioner->provisionUser(
        $response_data['attributes'],
        $response_data['name_id'],
        $idp_id
      );

      // Log the user in.
      user_login_finalize($account);

      // Store SAML session information.
      $this->sessionManager->setSamlSession(
        $response_data['session_index'],
        $response_data['name_id'],
        $idp_id
      );

      $this->messenger()->addStatus($this->t('Successfully logged in via SAML.'));

      // Redirect to relay state or homepage.
      $destination = $this->sessionManager->getRelayState() ?? $relay_state;
      return new RedirectResponse($destination);
    }
    catch (SamlException $e) {
      $this->logger('drupal_saml_bridge')->error('SAML ACS processing failed: @message', [
        '@message' => $e->getMessage(),
      ]);

      $this->messenger()->addError($this->t('SAML authentication failed: @message', [
        '@message' => $e->getMessage(),
      ]));

      return new RedirectResponse('/user/login');
    }
    catch (\Exception $e) {
      $this->logger('drupal_saml_bridge')->error('Unexpected error in ACS: @message', [
        '@message' => $e->getMessage(),
      ]);

      $this->messenger()->addError($this->t('An unexpected error occurred during authentication.'));
      return new RedirectResponse('/user/login');
    }
  }

  /**
   * Single Logout Service (SLS) endpoint.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request object.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   Response after processing logout.
   */
  public function singleLogoutService(Request $request): Response {
    try {
      $logout_request = $request->query->get('SAMLRequest') ?? $request->request->get('SAMLRequest');
      $logout_response = $request->query->get('SAMLResponse') ?? $request->request->get('SAMLResponse');

      if ($logout_request) {
        // IdP-initiated logout.
        return $this->handleIdpLogoutRequest($logout_request);
      }
      elseif ($logout_response) {
        // Response to our logout request.
        return $this->handleLogoutResponse($logout_response);
      }

      throw new SamlException('No SAML logout request or response received.');
    }
    catch (\Exception $e) {
      $this->logger('drupal_saml_bridge')->error('SLO processing failed: @message', [
        '@message' => $e->getMessage(),
      ]);

      user_logout();
      return new RedirectResponse('/');
    }
  }

  /**
   * Handle IdP-initiated logout request.
   *
   * @param string $logout_request
   *   The base64 encoded logout request.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   Logout response.
   */
  protected function handleIdpLogoutRequest(string $logout_request): Response {
    // Decode and validate logout request.
    $decoded = base64_decode($logout_request, TRUE);
    $xml = new \DOMDocument();
    $xml->loadXML($decoded);

    // Log out the user.
    user_logout();

    // Build and send logout response.
    $this->logger('drupal_saml_bridge')->info('Processed IdP-initiated logout.');

    return new Response('Logged out successfully.', 200);
  }

  /**
   * Handle logout response from IdP.
   *
   * @param string $logout_response
   *   The base64 encoded logout response.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   Redirect to homepage.
   */
  protected function handleLogoutResponse(string $logout_response): RedirectResponse {
    // Validate logout response.
    $this->logger('drupal_saml_bridge')->info('Received logout response from IdP.');

    // Complete local logout.
    user_logout();

    return new RedirectResponse('/');
  }

  /**
   * Determine which IdP sent the response.
   *
   * @param \DOMDocument $xml
   *   The SAML response XML.
   *
   * @return string
   *   The IdP ID.
   *
   * @throws \Drupal\drupal_saml_bridge\Exception\SamlException
   *   Thrown if IdP cannot be determined.
   */
  protected function determineIdpFromResponse(\DOMDocument $xml): string {
    $xpath = new \DOMXPath($xml);
    $xpath->registerNamespace('saml2', 'urn:oasis:names:tc:SAML:2.0:assertion');

    $issuer_nodes = $xpath->query('//saml2:Issuer');
    if ($issuer_nodes->length === 0) {
      throw new SamlException('Cannot determine IdP: No Issuer in response.');
    }

    $issuer = $issuer_nodes->item(0)->nodeValue;

    // Match issuer to configured IdPs.
    $config_factory = $this->configFactory();
    $idp_configs = $config_factory->listAll('drupal_saml_bridge.idp.');

    foreach ($idp_configs as $config_name) {
      $idp_config = $config_factory->get($config_name);
      if ($idp_config->get('entity_id') === $issuer) {
        // Extract IdP ID from config name.
        return substr($config_name, strlen('drupal_saml_bridge.idp.'));
      }
    }

    // Default to 'default' IdP if no match found.
    return 'default';
  }

}
