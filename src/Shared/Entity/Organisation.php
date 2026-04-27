<?php

declare(strict_types=1);
namespace App\Shared\Entity;

use App\Subscription\Entity\SubscriptionInvoice;
use App\User\Entity\User;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Organisation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $billingContact = null;

    #[ORM\OneToMany(targetEntity: User::class, mappedBy: 'organisation')]
    private Collection $members;

    #[ORM\OneToMany(targetEntity: SubscriptionInvoice::class, mappedBy: 'organisation')]
    private Collection $invoices;

    public function __construct()
    {
        $this->members = new ArrayCollection();
        $this->invoices = new ArrayCollection();
    }

    // Getters and setters...

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getBillingContact(): ?User
    {
        return $this->billingContact;
    }

    public function setBillingContact(User $billingContact): static
    {
        $this->billingContact = $billingContact;

        return $this;
    }

    public function getMembers(): Collection
    {
        return $this->members;
    }

    public function addMember(User $member): static
    {
        if (!$this->members->contains($member)) {
            $this->members[] = $member;
        }

        return $this;
    }

    public function removeMember(User $member): static
    {
        $this->members->removeElement($member);

        return $this;
    }

    public function getInvoices(): Collection
    {
        return $this->invoices;
    }

    public function addInvoice(SubscriptionInvoice $invoice): static
    {
        if (!$this->invoices->contains($invoice)) {
            $this->invoices[] = $invoice;
        }

        return $this;
    }

}