<?php

namespace Klsoft\Yii3CacheDoctrine\Entities;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'yii_cache')]
class YiiCache
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 128)]
    private string $id;

    #[ORM\Column(type: 'blob', nullable: true)]
    private mixed $data = null;

    #[ORM\Column(type: 'integer', length: 11, nullable: true)]
    private ?int $expire = null;

    /**
     * @return string
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * @param string $id
     */
    public function setId(string $id): void
    {
        $this->id = $id;
    }

    /**
     * @return string|null
     */
    public function getData(): ?string
    {
        if ($this->data !== null) {
            if (is_resource($this->data)) {
                $this->data = stream_get_contents($this->data);
            }
            return (string)$this->data;
        }
        return null;
    }

    /**
     * @param string|null $data
     */
    public function setData(?string $data): void
    {
        $this->data = $data;
    }

    /**
     * @return int|null
     */
    public function getExpire(): ?int
    {
        return $this->expire;
    }

    /**
     * @param int|null $expire
     */
    public function setExpire(?int $expire): void
    {
        $this->expire = $expire;
    }
}
