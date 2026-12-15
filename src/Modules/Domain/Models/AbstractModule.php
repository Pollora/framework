<?php

declare(strict_types=1);

namespace Pollora\Modules\Domain\Models;

use Pollora\Modules\Domain\Contracts\ModuleInterface;
use Pollora\Support\Domain\StringHelper;
use Pollora\Support\Domain\Value;

abstract class AbstractModule implements \Stringable, ModuleInterface
{
    /** @var array<string, mixed> */
    protected array $metadata = [];

    public function __construct(
        protected string $name,
        protected string $path
    ) {}

    public function getName(): string
    {
        return $this->name;
    }

    public function getLowerName(): string
    {
        return strtolower($this->name);
    }

    public function getStudlyName(): string
    {
        return StringHelper::studly($this->name);
    }

    public function getKebabName(): string
    {
        return StringHelper::kebab($this->name);
    }

    public function getSnakeName(): string
    {
        return StringHelper::snake($this->name);
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function setPath(string $path): static
    {
        $this->path = $path;

        return $this;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->metadata, $key, $default);
    }

    public function set(string $key, mixed $value): static
    {
        $metadata = $this->metadata;
        data_set($metadata, $key, $value);
        $this->metadata = Value::map($metadata);

        return $this;
    }

    public function getDescription(): string
    {
        return Value::string($this->get('description', ''));
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    protected function setMetadata(array $metadata): static
    {
        $this->metadata = $metadata;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getMetadata(): array
    {
        return $this->metadata;
    }

    public function __toString(): string
    {
        return $this->getStudlyName();
    }
}
