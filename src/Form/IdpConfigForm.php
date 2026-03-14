<?php

namespace Drupal\drupal_saml_bridge\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Form for configuring Identity Providers.
 */
class IdpConfigForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'drupal_saml_bridge_idp_config';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, $idp = NULL) {
    $config = NULL;
    $is_new = TRUE;

    if ($idp) {
      $config = $this->config("drupal_saml_bridge.idp.{$idp}");
      $is_new = FALSE;
    }

    $form['idp_id'] = [
      '#type' => 'machine_name',
      '#title' => $this->t('Identity Provider ID'),
      '#default_value' => $idp ?? '',
      '#machine_name' => [
        'exists' => [$this, 'idpExists'],
      ],
      '#disabled' => !$is_new,
      '#required' => TRUE,
    ];

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#default_value' => $config ? $config->get('label') : '',
      '#description' => $this->t('A human-readable name for this Identity Provider.'),
      '#required' => TRUE,
    ];

    $form['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enabled'),
      '#default_value' => $config ? $config->get('enabled') : TRUE,
      '#description' => $this->t('Enable or disable this Identity Provider.'),
    ];

    $form['idp_details'] = [
      '#type' => 'details',
      '#title' => $this->t('IdP Configuration'),
      '#open' => TRUE,
    ];

    $form['idp_details']['entity_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('IdP Entity ID'),
      '#default_value' => $config ? $config->get('entity_id') : '',
      '#description' => $this->t('The unique identifier for this Identity Provider.'),
      '#required' => TRUE,
    ];

    $form['idp_details']['sso_url'] = [
      '#type' => 'url',
      '#title' => $this->t('Single Sign-On URL'),
      '#default_value' => $config ? $config->get('sso_url') : '',
      '#description' => $this->t('The IdP\'s SSO endpoint URL.'),
      '#required' => TRUE,
    ];

    $form['idp_details']['slo_url'] = [
      '#type' => 'url',
      '#title' => $this->t('Single Logout URL'),
      '#default_value' => $config ? $config->get('slo_url') : '',
      '#description' => $this->t('The IdP\'s SLO endpoint URL (optional).'),
    ];

    $form['idp_details']['certificate'] = [
      '#type' => 'textarea',
      '#title' => $this->t('IdP Certificate'),
      '#default_value' => $config ? $config->get('certificate') : '',
      '#description' => $this->t('The X.509 certificate used by the IdP for signing. Include BEGIN/END lines.'),
      '#rows' => 8,
      '#required' => TRUE,
    ];

    $form['metadata_import'] = [
      '#type' => 'details',
      '#title' => $this->t('Import from Metadata XML'),
      '#open' => FALSE,
    ];

    $form['metadata_import']['metadata_xml'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Metadata XML'),
      '#description' => $this->t('Paste IdP metadata XML here to auto-populate fields above.'),
      '#rows' => 10,
    ];

    $form['metadata_import']['import_metadata'] = [
      '#type' => 'button',
      '#value' => $this->t('Parse Metadata'),
      '#ajax' => [
        'callback' => '::parseMetadata',
        'wrapper' => 'idp-config-wrapper',
      ],
    ];

    $form['attribute_mapping'] = [
      '#type' => 'details',
      '#title' => $this->t('Attribute Mapping'),
      '#open' => FALSE,
    ];

    $mapping = $config ? $config->get('attribute_mapping') : [];

    $form['attribute_mapping']['username'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Username attribute'),
      '#default_value' => $mapping['username'] ?? 'uid',
      '#description' => $this->t('SAML attribute to use for Drupal username.'),
    ];

    $form['attribute_mapping']['mail'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Email attribute'),
      '#default_value' => $mapping['mail'] ?? 'mail',
      '#description' => $this->t('SAML attribute to use for email address.'),
    ];

    $form['attribute_mapping']['first_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('First name attribute'),
      '#default_value' => $mapping['first_name'] ?? 'givenName',
    ];

    $form['attribute_mapping']['last_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Last name attribute'),
      '#default_value' => $mapping['last_name'] ?? 'sn',
    ];

    $form['actions'] = [
      '#type' => 'actions',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save Identity Provider'),
      '#button_type' => 'primary',
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $idp_id = $form_state->getValue('idp_id');

    $attribute_mapping = [
      'username' => $form_state->getValue('username'),
      'mail' => $form_state->getValue('mail'),
      'first_name' => $form_state->getValue('first_name'),
      'last_name' => $form_state->getValue('last_name'),
    ];

    $this->configFactory()
      ->getEditable("drupal_saml_bridge.idp.{$idp_id}")
      ->set('label', $form_state->getValue('label'))
      ->set('enabled', $form_state->getValue('enabled'))
      ->set('entity_id', $form_state->getValue('entity_id'))
      ->set('sso_url', $form_state->getValue('sso_url'))
      ->set('slo_url', $form_state->getValue('slo_url'))
      ->set('certificate', $form_state->getValue('certificate'))
      ->set('attribute_mapping', $attribute_mapping)
      ->save();

    $this->messenger()->addStatus($this->t('Identity Provider configuration saved.'));

    $form_state->setRedirect('drupal_saml_bridge.idp_list');
  }

  /**
   * Check if an IdP ID already exists.
   *
   * @param string $idp_id
   *   The IdP ID to check.
   *
   * @return bool
   *   TRUE if exists, FALSE otherwise.
   */
  public function idpExists($idp_id) {
    $config = $this->configFactory()->get("drupal_saml_bridge.idp.{$idp_id}");
    return !$config->isNew();
  }

}
