<?php
/**
 * AI provider that answers locally, registered with the real WordPress AI client.
 *
 * @package ItsDZ\Doczur\Tests
 */

// phpcs:disable

namespace ItsDZ\Doczur\Tests\Stubs;

use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\Contracts\ProviderInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\TextGenerationModelInterface;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;

final class Local_AI_Provider implements ProviderInterface {
	/** @var string|\Throwable Reply, or an error to throw. */
	public static $reply = '';

	/** @var string[] Prompts received, oldest first. */
	public static $prompts = array();

	/** @var string Instructions received last. */
	public static $instructions = '';

	public static function metadata(): ProviderMetadata {
		return new ProviderMetadata( 'itsdz-local', 'Local', ProviderTypeEnum::server() );
	}

	public static function model( string $id, ?ModelConfig $config = null ): ModelInterface {
		return new Local_AI_Model( $config ?? new ModelConfig() );
	}

	public static function availability(): ProviderAvailabilityInterface {
		return new class() implements ProviderAvailabilityInterface {
			public function isConfigured(): bool {
				return true;
			}
		};
	}

	public static function modelMetadataDirectory(): ModelMetadataDirectoryInterface {
		return new class() implements ModelMetadataDirectoryInterface {
			public function listModelMetadata(): array {
				return array( Local_AI_Provider::model_metadata() );
			}

			public function hasModelMetadata( string $id ): bool {
				return 'local-1' === $id;
			}

			public function getModelMetadata( string $id ): ModelMetadata {
				return Local_AI_Provider::model_metadata();
			}
		};
	}

	public static function model_metadata(): ModelMetadata {
		return new ModelMetadata(
			'local-1',
			'Local 1',
			array( CapabilityEnum::textGeneration() ),
			array(
				new SupportedOption( OptionEnum::inputModalities(), array( array( ModalityEnum::text() ) ) ),
				new SupportedOption( OptionEnum::outputModalities(), array( array( ModalityEnum::text() ) ) ),
				new SupportedOption( OptionEnum::systemInstruction() ),
				new SupportedOption( OptionEnum::maxTokens() ),
			)
		);
	}
}

final class Local_AI_Model implements ModelInterface, TextGenerationModelInterface {
	private $config;

	public function __construct( ModelConfig $config ) {
		$this->config = $config;
	}

	public function metadata(): ModelMetadata {
		return Local_AI_Provider::model_metadata();
	}

	public function providerMetadata(): ProviderMetadata {
		return Local_AI_Provider::metadata();
	}

	public function setConfig( ModelConfig $config ): void {
		$this->config = $config;
	}

	public function getConfig(): ModelConfig {
		return $this->config;
	}

	public function generateTextResult( array $prompt ): GenerativeAiResult {
		Local_AI_Provider::$prompts[]    = $prompt[0]->getParts()[0]->getText();
		Local_AI_Provider::$instructions = (string) $this->config->getSystemInstruction();

		if ( Local_AI_Provider::$reply instanceof \Throwable ) {
			throw Local_AI_Provider::$reply;
		}

		return new GenerativeAiResult(
			'local',
			array( new Candidate( new ModelMessage( array( new MessagePart( Local_AI_Provider::$reply ) ) ), FinishReasonEnum::stop() ) ),
			new TokenUsage( 1, 1, 2 ),
			$this->providerMetadata(),
			$this->metadata()
		);
	}
}
