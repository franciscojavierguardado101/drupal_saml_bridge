<?php

namespace Drupal\drupal_saml_bridge\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Url;
use Drupal\Core\Routing\UrlGeneratorInterface;

/**
 * Service for generating SAML metadata.
 */
class MetadataGenerator {

  /**
   * The config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The URL generator.
   *
   * @var \Drupal\Core\Routing\UrlGeneratorInterface
   */
  protected $urlGenerator;

  /**
   * Constructs a MetadataGenerator object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Routing\UrlGeneratorInterface $url_generator
   *   The URL generator.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    UrlGeneratorInterface $url_generator
  ) {
    $this->configFactory = $config_factory;
    $this->urlGenerator = $url_generator;
  }

  /**
   * Generate SP metadata XML.
   *
   * @return string
   *   The metadata XML.
   */
  public function generateMetadata(): string {
    $config = $this->configFactory->get('drupal_saml_bridge.settings');

    $entity_id = $config->get('sp_entity_id') ?? \Drupal::request()->getSchemeAndHttpHost();
    $acs_url = $this->urlGenerator->generateFromRoute('drupal_saml_bridge.acs', [], ['absolute' => TRUE]);
    $sls_url = $this->urlGenerator->generateFromRoute('drupal_saml_bridge.sls', [], ['absolute' => TRUE]);

    $valid_until = gmdate('Y-m-d\TH:i:s\Z', strtotime('+7 days'));

    $xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<md:EntityDescriptor
    xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
    xmlns:ds="http://www.w3.org/2000/09/xmldsig#"
    entityID="{$entity_id}"
    validUntil="{$valid_until}">
    
    <md:SPSSODescriptor
        AuthnRequestsSigned="true"
        WantAssertionsSigned="true"
        protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">
        
        <md:KeyDescriptor use="signing">
            <ds:KeyInfo>
                <ds:X509Data>
                    <ds:X509Certificate>{$this->getCertificate()}</ds:X509Certificate>
                </ds:X509Data>
            </ds:KeyInfo>
        </md:KeyDescriptor>
        
        <md:KeyDescriptor use="encryption">
            <ds:KeyInfo>
                <ds:X509Data>
                    <ds:X509Certificate>{$this->getCertificate()}</ds:X509Certificate>
                </ds:X509Data>
            </ds:KeyInfo>
        </md:KeyDescriptor>
        
        <md:SingleLogoutService
            Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect"
            Location="{$sls_url}"/>
        
        <md:NameIDFormat>urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress</md:NameIDFormat>
        <md:NameIDFormat>urn:oasis:names:tc:SAML:2.0:nameid-format:persistent</md:NameIDFormat>
        <md:NameIDFormat>urn:oasis:names:tc:SAML:2.0:nameid-format:transient</md:NameIDFormat>
        
        <md:AssertionConsumerService
            index="1"
            isDefault="true"
            Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST"
            Location="{$acs_url}"/>
    </md:SPSSODescriptor>
    
    <md:Organization>
        <md:OrganizationName xml:lang="en">{$this->getOrganizationName()}</md:OrganizationName>
        <md:OrganizationDisplayName xml:lang="en">{$this->getOrganizationName()}</md:OrganizationDisplayName>
        <md:OrganizationURL xml:lang="en">{$entity_id}</md:OrganizationURL>
    </md:Organization>
    
    <md:ContactPerson contactType="technical">
        <md:GivenName>Technical Support</md:GivenName>
        <md:EmailAddress>{$this->getContactEmail()}</md:EmailAddress>
    </md:ContactPerson>
</md:EntityDescriptor>
XML;

    return $xml;
  }

  /**
   * Get SP certificate without headers/footers.
   *
   * @return string
   *   The certificate string.
   */
  protected function getCertificate(): string {
    $config = $this->configFactory->get('drupal_saml_bridge.settings');
    $cert = $config->get('sp_certificate') ?? '';

    // Remove headers, footers, and whitespace.
    $cert = str_replace(['-----BEGIN CERTIFICATE-----', '-----END CERTIFICATE-----', "\n", "\r"], '', $cert);

    return $cert;
  }

  /**
   * Get organization name.
   *
   * @return string
   *   The organization name.
   */
  protected function getOrganizationName(): string {
    $config = $this->configFactory->get('drupal_saml_bridge.settings');
    return $config->get('organization_name') ?? \Drupal::config('system.site')->get('name');
  }

  /**
   * Get contact email.
   *
   * @return string
   *   The contact email.
   */
  protected function getContactEmail(): string {
    $config = $this->configFactory->get('drupal_saml_bridge.settings');
    return $config->get('contact_email') ?? \Drupal::config('system.site')->get('mail');
  }

}
