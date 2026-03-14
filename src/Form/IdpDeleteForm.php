<?php

namespace Drupal\drupal_saml_bridge\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Confirmation form for deleting an Identity Provider.
 */
class IdpDeleteForm extends ConfirmFormBase {

  /**
   * The IdP ID to delete.
   *
   * @var string
   */
  protected $idpId;

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'drupal_saml_bridge_idp_delete';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, $idp = NULL) {
    $this->idpId = $idp;

    $config = $this->config("drupal_saml_bridge.idp.{$idp}");

    $form['warning'] = [
      '#markup' => '<p><strong>' . $this->t('Warning: This action cannot be undone.') . '</strong></p>',
    ];

    $form['details'] = [
      '#markup' => '<p>' . $this->t('You are about to delete the Identity Provider: <em>@label</em>', [
        '@label' => $config->get('label') ?? $idp,
      ]) . '</p>',
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    return $this->t('Are you sure you want to delete this Identity Provider?');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    return new Url('drupal_saml_bridge.idp_list');
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->configFactory()
      ->getEditable("drupal_saml_bridge.idp.{$this->idpId}")
      ->delete();

    $this->messenger()->addStatus($this->t('Identity Provider has been deleted.'));

    $form_state->setRedirect('drupal_saml_bridge.idp_list');
  }

}
