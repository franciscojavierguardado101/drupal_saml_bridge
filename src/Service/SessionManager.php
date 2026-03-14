<?php

namespace Drupal\drupal_saml_bridge\Service;

use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;

/**
 * Service for managing SAML sessions.
 */
class SessionManager {

  /**
   * The session.
   *
   * @var \Symfony\Component\HttpFoundation\Session\SessionInterface
   */
  protected $session;

  /**
   * The config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The logger.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected $logger;

  /**
   * Constructs a SessionManager object.
   *
   * @param \Symfony\Component\HttpFoundation\Session\SessionInterface $session
   *   The session.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   The logger factory.
   */
  public function __construct(
    SessionInterface $session,
    ConfigFactoryInterface $config_factory,
    LoggerChannelFactoryInterface $logger_factory
  ) {
    $this->session = $session;
    $this->configFactory = $config_factory;
    $this->logger = $logger_factory->get('drupal_saml_bridge');
  }

  /**
   * Set SAML session data.
   *
   * @param string $session_index
   *   The SAML session index.
   * @param string $name_id
   *   The SAML NameID.
   * @param string $idp_id
   *   The Identity Provider ID.
   */
  public function setSamlSession(string $session_index, string $name_id, string $idp_id): void {
    $this->session->set('saml_authenticated', TRUE);
    $this->session->set('saml_session_index', $session_index);
    $this->session->set('saml_name_id', $name_id);
    $this->session->set('saml_idp_id', $idp_id);

    $this->logger->info('SAML session established for NameID @name_id', [
      '@name_id' => $name_id,
    ]);
  }

  /**
   * Get SAML session index.
   *
   * @return string|null
   *   The session index or NULL if not set.
   */
  public function getSessionIndex(): ?string {
    return $this->session->get('saml_session_index');
  }

  /**
   * Get SAML NameID.
   *
   * @return string|null
   *   The NameID or NULL if not set.
   */
  public function getNameId(): ?string {
    return $this->session->get('saml_name_id');
  }

  /**
   * Get IdP ID.
   *
   * @return string|null
   *   The IdP ID or NULL if not set.
   */
  public function getIdpId(): ?string {
    return $this->session->get('saml_idp_id');
  }

  /**
   * Check if user is authenticated via SAML.
   *
   * @return bool
   *   TRUE if SAML authenticated, FALSE otherwise.
   */
  public function isSamlAuthenticated(): bool {
    return (bool) $this->session->get('saml_authenticated', FALSE);
  }

  /**
   * Clear SAML session data.
   */
  public function clearSamlSession(): void {
    $this->session->remove('saml_authenticated');
    $this->session->remove('saml_session_index');
    $this->session->remove('saml_name_id');
    $this->session->remove('saml_idp_id');

    $this->logger->info('SAML session cleared.');
  }

  /**
   * Set relay state for post-authentication redirect.
   *
   * @param string $relay_state
   *   The relay state URL.
   */
  public function setRelayState(string $relay_state): void {
    $this->session->set('saml_relay_state', $relay_state);
  }

  /**
   * Get and clear relay state.
   *
   * @return string|null
   *   The relay state or NULL if not set.
   */
  public function getRelayState(): ?string {
    $relay_state = $this->session->get('saml_relay_state');
    $this->session->remove('saml_relay_state');
    return $relay_state;
  }

}
