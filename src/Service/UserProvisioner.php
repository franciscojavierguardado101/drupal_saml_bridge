<?php

namespace Drupal\drupal_saml_bridge\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\externalauth\ExternalAuthInterface;
use Drupal\user\UserInterface;
use Drupal\drupal_saml_bridge\Exception\SamlException;

/**
 * Service for provisioning users from SAML attributes.
 */
class UserProvisioner {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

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
   * The external auth service.
   *
   * @var \Drupal\externalauth\ExternalAuthInterface
   */
  protected $externalAuth;

  /**
   * Constructs a UserProvisioner object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   The logger factory.
   * @param \Drupal\externalauth\ExternalAuthInterface $external_auth
   *   The external auth service.
   */
  public function __construct(
    EntityTypeManagerInterface $entity_type_manager,
    ConfigFactoryInterface $config_factory,
    LoggerChannelFactoryInterface $logger_factory,
    ExternalAuthInterface $external_auth
  ) {
    $this->entityTypeManager = $entity_type_manager;
    $this->configFactory = $config_factory;
    $this->logger = $logger_factory->get('drupal_saml_bridge');
    $this->externalAuth = $external_auth;
  }

  /**
   * Provision or update a user based on SAML attributes.
   *
   * @param array $attributes
   *   The SAML attributes.
   * @param string $name_id
   *   The SAML NameID.
   * @param string $idp_id
   *   The Identity Provider ID.
   *
   * @return \Drupal\user\UserInterface
   *   The provisioned user account.
   *
   * @throws \Drupal\drupal_saml_bridge\Exception\SamlException
   *   Thrown if user provisioning fails.
   */
  public function provisionUser(array $attributes, string $name_id, string $idp_id): UserInterface {
    $authname = $this->generateAuthname($name_id, $idp_id);

    // Try to load existing user.
    $account = $this->externalAuth->load($authname, 'drupal_saml_bridge');

    if ($account) {
      // Update existing user.
      $this->updateUser($account, $attributes, $idp_id);
      $this->logger->info('Updated existing user @username from SAML', [
        '@username' => $account->getAccountName(),
      ]);
    }
    else {
      // Check if JIT provisioning is enabled.
      $jit_enabled = $this->configFactory->get('drupal_saml_bridge.settings')
        ->get('enable_jit_provisioning') ?? TRUE;

      if (!$jit_enabled) {
        throw new SamlException('Just-in-time user provisioning is disabled. User account does not exist.');
      }

      // Create new user.
      $account = $this->createUser($attributes, $name_id, $authname, $idp_id);
      $this->logger->info('Created new user @username via JIT provisioning', [
        '@username' => $account->getAccountName(),
      ]);
    }

    return $account;
  }

  /**
   * Create a new user account.
   *
   * @param array $attributes
   *   The SAML attributes.
   * @param string $name_id
   *   The SAML NameID.
   * @param string $authname
   *   The external auth name.
   * @param string $idp_id
   *   The Identity Provider ID.
   *
   * @return \Drupal\user\UserInterface
   *   The created user account.
   */
  protected function createUser(array $attributes, string $name_id, string $authname, string $idp_id): UserInterface {
    $user_data = $this->extractUserData($attributes, $idp_id);

    // Ensure we have at least a username.
    if (empty($user_data['name'])) {
      $user_data['name'] = $this->generateUsername($name_id);
    }

    // Create the user via external auth.
    $account = $this->externalAuth->register($authname, 'drupal_saml_bridge', $user_data);

    // Apply additional mappings.
    $this->applyAttributeMappings($account, $attributes, $idp_id);

    return $account;
  }

  /**
   * Update an existing user account.
   *
   * @param \Drupal\user\UserInterface $account
   *   The user account to update.
   * @param array $attributes
   *   The SAML attributes.
   * @param string $idp_id
   *   The Identity Provider ID.
   */
  protected function updateUser(UserInterface $account, array $attributes, string $idp_id): void {
    $update_on_login = $this->configFactory->get('drupal_saml_bridge.settings')
      ->get('update_user_on_login') ?? TRUE;

    if (!$update_on_login) {
      return;
    }

    $this->applyAttributeMappings($account, $attributes, $idp_id);
  }

  /**
   * Extract basic user data from SAML attributes.
   *
   * @param array $attributes
   *   The SAML attributes.
   * @param string $idp_id
   *   The Identity Provider ID.
   *
   * @return array
   *   User data array.
   */
  protected function extractUserData(array $attributes, string $idp_id): array {
    $mapping = $this->configFactory->get("drupal_saml_bridge.idp.{$idp_id}")
      ->get('attribute_mapping') ?? [];

    $user_data = [
      'status' => 1,
    ];

    // Map username.
    if (!empty($mapping['username']) && !empty($attributes[$mapping['username']])) {
      $user_data['name'] = $attributes[$mapping['username']];
    }

    // Map email.
    if (!empty($mapping['mail']) && !empty($attributes[$mapping['mail']])) {
      $user_data['mail'] = $attributes[$mapping['mail']];
    }

    return $user_data;
  }

  /**
   * Apply attribute mappings to user account.
   *
   * @param \Drupal\user\UserInterface $account
   *   The user account.
   * @param array $attributes
   *   The SAML attributes.
   * @param string $idp_id
   *   The Identity Provider ID.
   */
  protected function applyAttributeMappings(UserInterface $account, array $attributes, string $idp_id): void {
    $mappings = $this->configFactory->get('drupal_saml_bridge.attribute_mapping')
      ->get('mappings') ?? [];

    foreach ($mappings as $mapping) {
      if (empty($mapping['saml_attribute']) || empty($mapping['drupal_field'])) {
        continue;
      }

      $saml_attr = $mapping['saml_attribute'];
      if (!isset($attributes[$saml_attr])) {
        continue;
      }

      $field_name = $mapping['drupal_field'];
      if (!$account->hasField($field_name)) {
        continue;
      }

      $value = $attributes[$saml_attr];
      $account->set($field_name, $value);
    }

    // Apply role mappings.
    $this->applyRoleMappings($account, $attributes, $idp_id);

    $account->save();
  }

  /**
   * Apply role mappings based on SAML attributes.
   *
   * @param \Drupal\user\UserInterface $account
   *   The user account.
   * @param array $attributes
   *   The SAML attributes.
   * @param string $idp_id
   *   The Identity Provider ID.
   */
  protected function applyRoleMappings(UserInterface $account, array $attributes, string $idp_id): void {
    $role_mappings = $this->configFactory->get('drupal_saml_bridge.settings')
      ->get('role_mappings') ?? [];

    $role_attribute = $this->configFactory->get('drupal_saml_bridge.settings')
      ->get('role_attribute') ?? 'roles';

    if (empty($attributes[$role_attribute])) {
      return;
    }

    $saml_roles = is_array($attributes[$role_attribute])
      ? $attributes[$role_attribute]
      : [$attributes[$role_attribute]];

    $assigned_roles = [];
    foreach ($saml_roles as $saml_role) {
      if (isset($role_mappings[$saml_role])) {
        $assigned_roles[] = $role_mappings[$saml_role];
      }
    }

    if (!empty($assigned_roles)) {
      foreach ($assigned_roles as $role_id) {
        $account->addRole($role_id);
      }
    }
  }

  /**
   * Generate an authname for external auth.
   *
   * @param string $name_id
   *   The SAML NameID.
   * @param string $idp_id
   *   The Identity Provider ID.
   *
   * @return string
   *   The generated authname.
   */
  protected function generateAuthname(string $name_id, string $idp_id): string {
    return "{$idp_id}:{$name_id}";
  }

  /**
   * Generate a username from NameID.
   *
   * @param string $name_id
   *   The SAML NameID.
   *
   * @return string
   *   A sanitized username.
   */
  protected function generateUsername(string $name_id): string {
    // If NameID is an email, use the part before @.
    if (strpos($name_id, '@') !== FALSE) {
      $username = substr($name_id, 0, strpos($name_id, '@'));
    }
    else {
      $username = $name_id;
    }

    // Sanitize the username.
    $username = preg_replace('/[^a-zA-Z0-9._-]/', '_', $username);

    // Ensure uniqueness.
    $base_username = $username;
    $counter = 1;
    while ($this->usernameExists($username)) {
      $username = $base_username . '_' . $counter;
      $counter++;
    }

    return $username;
  }

  /**
   * Check if a username already exists.
   *
   * @param string $username
   *   The username to check.
   *
   * @return bool
   *   TRUE if username exists, FALSE otherwise.
   */
  protected function usernameExists(string $username): bool {
    $users = $this->entityTypeManager->getStorage('user')->loadByProperties([
      'name' => $username,
    ]);
    return !empty($users);
  }

}
