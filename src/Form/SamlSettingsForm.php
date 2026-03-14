<?php

namespace Drupal\drupal_saml_bridge\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Configure SAML authentication settings.
 */
class SamlSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['drupal_saml_bridge.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'drupal_saml_bridge_settings';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('drupal_saml_bridge.settings');

    $form['sp_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('Service Provider Settings'),
      '#open' => TRUE,
    ];

    $form['sp_settings']['sp_entity_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('SP Entity ID'),
      '#default_value' => $config->get('sp_entity_id') ?? \Drupal::request()->getSchemeAndHttpHost(),
      '#description' => $this->t('The unique identifier for this Service Provider. Defaults to the site URL.'),
      '#required' => TRUE,
    ];

    $form['sp_settings']['sp_certificate'] = [
      '#type' => 'textarea',
      '#title' => $this->t('SP Certificate'),
      '#default_value' => $config->get('sp_certificate'),
      '#description' => $this->t('The X.509 certificate for signing and encryption. Include BEGIN/END lines.'),
      '#rows' => 8,
    ];

    $form['sp_settings']['sp_private_key'] = [
      '#type' => 'textarea',
      '#title' => $this->t('SP Private Key'),
      '#default_value' => $config->get('sp_private_key'),
      '#description' => $this->t('The private key corresponding to the certificate. Include BEGIN/END lines. Store securely!'),
      '#rows' => 8,
    ];

    $form['sp_settings']['generate_keys'] = [
      '#type' => 'markup',
      '#markup' => '<p><em>' . $this->t('Generate a certificate/key pair using: <code>openssl req -x509 -newkey rsa:4096 -keyout key.pem -out cert.pem -days 3650 -nodes</code>') . '</em></p>',
    ];

    $form['user_provisioning'] = [
      '#type' => 'details',
      '#title' => $this->t('User Provisioning'),
      '#open' => TRUE,
    ];

    $form['user_provisioning']['enable_jit_provisioning'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable Just-in-Time (JIT) provisioning'),
      '#default_value' => $config->get('enable_jit_provisioning') ?? TRUE,
      '#description' => $this->t('Automatically create user accounts when users authenticate via SAML for the first time.'),
    ];

    $form['user_provisioning']['update_user_on_login'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Update user attributes on every login'),
      '#default_value' => $config->get('update_user_on_login') ?? TRUE,
      '#description' => $this->t('Sync user attributes from SAML response on each login.'),
    ];

    $form['user_provisioning']['role_attribute'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Role attribute name'),
      '#default_value' => $config->get('role_attribute') ?? 'roles',
      '#description' => $this->t('The SAML attribute containing role information.'),
    ];

    $form['security'] = [
      '#type' => 'details',
      '#title' => $this->t('Security Settings'),
      '#open' => FALSE,
    ];

    $form['security']['require_signature'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Require signed SAML responses'),
      '#default_value' => $config->get('require_signature') ?? TRUE,
      '#description' => $this->t('Reject responses that are not digitally signed.'),
    ];

    $form['security']['require_encryption'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Require encrypted assertions'),
      '#default_value' => $config->get('require_encryption') ?? FALSE,
      '#description' => $this->t('Require SAML assertions to be encrypted.'),
    ];

    $form['security']['timestamp_tolerance'] = [
      '#type' => 'number',
      '#title' => $this->t('Timestamp tolerance (seconds)'),
      '#default_value' => $config->get('timestamp_tolerance') ?? 300,
      '#description' => $this->t('Clock skew tolerance for timestamp validation. Default: 300 seconds (5 minutes).'),
      '#min' => 0,
      '#max' => 3600,
    ];

    $form['organization'] = [
      '#type' => 'details',
      '#title' => $this->t('Organization Information'),
      '#description' => $this->t('This information appears in the SP metadata.'),
      '#open' => FALSE,
    ];

    $form['organization']['organization_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Organization name'),
      '#default_value' => $config->get('organization_name') ?? \Drupal::config('system.site')->get('name'),
    ];

    $form['organization']['contact_email'] = [
      '#type' => 'email',
      '#title' => $this->t('Technical contact email'),
      '#default_value' => $config->get('contact_email') ?? \Drupal::config('system.site')->get('mail'),
    ];

    $form['metadata_link'] = [
      '#type' => 'item',
      '#title' => $this->t('SP Metadata URL'),
      '#markup' => '<p><strong>' . \Drupal::request()->getSchemeAndHttpHost() . '/saml/metadata</strong></p>',
      '#description' => $this->t('Provide this URL to your Identity Provider administrators.'),
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->config('drupal_saml_bridge.settings')
      ->set('sp_entity_id', $form_state->getValue('sp_entity_id'))
      ->set('sp_certificate', $form_state->getValue('sp_certificate'))
      ->set('sp_private_key', $form_state->getValue('sp_private_key'))
      ->set('enable_jit_provisioning', $form_state->getValue('enable_jit_provisioning'))
      ->set('update_user_on_login', $form_state->getValue('update_user_on_login'))
      ->set('role_attribute', $form_state->getValue('role_attribute'))
      ->set('require_signature', $form_state->getValue('require_signature'))
      ->set('require_encryption', $form_state->getValue('require_encryption'))
      ->set('timestamp_tolerance', $form_state->getValue('timestamp_tolerance'))
      ->set('organization_name', $form_state->getValue('organization_name'))
      ->set('contact_email', $form_state->getValue('contact_email'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
