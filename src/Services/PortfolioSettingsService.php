<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\PortfolioException;
use App\Helpers\PortfolioInput;
use App\Repositories\PortfolioRepository;
use stdClass;

final class PortfolioSettingsService
{
    private const RULES = [
        'AccentColor' => ['string', 50, '45,100%,72%'],
        'AccentColorLight' => ['string', 50, '45,100%,80%'],
        'AccentColorDark' => ['string', 50, '45,80%,60%'],
        'BackgroundColor' => ['string', 50, '240,2%,13%'],
        'SurfaceColor' => ['string', 50, '240,1%,17%'],
        'BorderColor' => ['string', 50, '0,0%,22%'],
        'TextColor' => ['string', 50, '0,0%,98%'],
        'TextMutedColor' => ['string', 50, '0,0%,84%'],
        'BodyFont' => ['string', 100, '\'Poppins\', sans-serif'],
        'BaseFontSize' => ['int', 0, 14],
        'HeadingScale' => ['int', 0, 100],
        'BorderRadius' => ['int', 0, 14],
        'SidebarWidth' => ['int', 0, 290],
        'ShowParticles' => ['bool', 0, true],
        'ParticlesColor' => ['string', 50, '#ffffff'],
        'CardPadding' => ['int', 0, 20],
        'SiteTitle' => ['string', 200, 'Akash Singh'],
        'SiteDescription' => ['string', 200, 'Portfolio'],
        'HeroTitle' => ['string', 200, 'About me'],
        'HeroSubtitle' => ['string', 200, 'What I\'m doing'],
        'ResumeTitle' => ['string', 200, 'Resume'],
        'PortfolioTitle' => ['string', 200, 'Portfolio'],
        'BlogTitle' => ['string', 200, 'Blog'],
        'ContactTitle' => ['string', 200, 'Contact'],
        'TestimonialsTitle' => ['string', 200, 'Testimonials'],
        'ContactEmailLabel' => ['string', 200, 'Email'],
        'ContactPhoneLabel' => ['string', 200, 'Phone'],
        'ContactBirthdayLabel' => ['string', 200, 'Birthday'],
        'ContactLocationLabel' => ['string', 200, 'Location'],
        'MapEmbedUrl' => ['url', 500, ''],
        'ShowMap' => ['bool', 0, true],
        'ContactSuccessMessage' => ['string', 200, 'Message Sent Successfully!'],
        'ContactSuccessSubtext' => ['string', 500, 'Thank you for reaching out. I\'ll get back to you soon.'],
        'DownloadCvText' => ['string', 200, 'Download CV'],
        'ParticleCount' => ['int', 0, 60],
        'ParticleSpeed' => ['int', 0, 1],
        'ParticleOpacity' => ['decimal', 0, 0.3],
        'ParticleSize' => ['int', 0, 2],
        'PortfolioCategories' => ['string', 500, 'All,Web design,Applications,Web development'],
        'ResumeUrl' => ['?local-url', 1000, null],
        'MobileExperienceValue' => ['string', 40, '2+'],
        'MobileExperienceLabel' => ['string', 100, 'Years Exp'],
        'MobileExperienceCaption' => ['string', 120, 'Android & Flutter'],
        'MobileServicesValue' => ['string', 40, '6+'],
        'MobileServicesLabel' => ['string', 100, 'Services'],
        'MobileServicesCaption' => ['string', 120, 'Shipped & Live'],
        'MobileTechTitle' => ['string', 100, 'CORE TECHNOLOGIES'],
        'MobileTechSubtitle' => ['string', 120, 'Native & Hybrid'],
        'MobileTechnologies' => ['string', 1000, 'Android SDK,Kotlin,Flutter & Dart,Java,RESTful APIs,SQLite / Room'],
        'MobileAboutGreeting' => ['string', 120, 'Hi everyone,'],
        'MobileAboutHeadline' => ['string', 200, 'Welcome to my tech world! 👋'],
        'MobileAboutHeadlineAccent' => ['string', 100, 'tech world!'],
    ];

    public function __construct(private PortfolioRepository $repository) {}

    public function get(): array
    {
        $row = $this->repository->one('SELECT * FROM portfolio_SiteSettings ORDER BY Id LIMIT 1');
        if (!$row) {
            $fields = [];
            foreach (self::RULES as $name => [, , $default]) {
                $fields[$name] = $default;
            }
            $row = ['Id' => 0, 'AppearanceJson' => null] + $fields;
        }
        $row['Appearance'] = $row['AppearanceJson'] ? json_decode($row['AppearanceJson']) : null;
        unset($row['AppearanceJson']);
        $row['ShowParticles'] = (bool) $row['ShowParticles'];
        $row['ShowMap'] = (bool) $row['ShowMap'];
        $row['ParticleOpacity'] = (float) $row['ParticleOpacity'];
        return PortfolioContentService::dto($row);
    }

    public function save(array $body): array
    {
        $fields = PortfolioInput::validate($body, self::RULES);
        if (isset($body['appearance'])) {
            $this->validateAppearance($body['appearance']);
            $fields['AppearanceJson'] = json_encode($body['appearance'], JSON_THROW_ON_ERROR);
        }
        $current = $this->repository->one('SELECT Id FROM portfolio_SiteSettings ORDER BY Id LIMIT 1');
        if ($current) {
            $this->repository->update('SiteSettings', $current['Id'], $fields);
        } else {
            $this->repository->insert('SiteSettings', ['Id' => 1] + $fields);
        }
        return $this->get();
    }

    public function setResumeUrl(string $url): void
    {
        $current = $this->repository->one('SELECT Id FROM portfolio_SiteSettings ORDER BY Id LIMIT 1 FOR UPDATE');
        if ($current) {
            $this->repository->update('SiteSettings', $current['Id'], ['ResumeUrl' => $url]);
        } else {
            $this->save(['resumeurl' => $url]);
        }
    }

    private function validateAppearance(mixed $appearance): void
    {
        if (!$appearance instanceof stdClass
            || ($appearance->version ?? 1) !== 1
            || !in_array($appearance->defaultMode ?? 'system', ['system', 'light', 'dark'], true)
            || !is_array($appearance->themes ?? null) || count($appearance->themes) < 1 || count($appearance->themes) > 12) {
            throw new PortfolioException(400, 'Invalid appearance configuration.');
        }
        $ids = [];
        $palettes = ['background', 'surface', 'elevated', 'sidebar', 'text', 'muted', 'border',
            'accent', 'secondary', 'success', 'warning', 'danger'];
        foreach ($appearance->themes as $theme) {
            if (!$theme instanceof stdClass || !is_string($theme->id ?? null)
                || !preg_match('/^[a-z0-9-]{1,60}$/D', $theme->id)
                || in_array($theme->id, $ids, true) || !is_string($theme->name ?? null)
                || trim($theme->name) === '' || mb_strlen($theme->name) > 60) {
                throw new PortfolioException(400, 'Invalid theme or duplicate theme ID.');
            }
            $ids[] = $theme->id;
            foreach (['light', 'dark'] as $mode) {
                foreach ($palettes as $color) {
                    $value = $theme->$mode->$color ?? null;
                    if (!is_string($value) || !preg_match('/^#[0-9a-f]{6}$/iD', $value)) {
                        throw new PortfolioException(400, 'Theme palette requires six-digit hex colors.');
                    }
                }
            }
            foreach (['bodyFont', 'headingFont'] as $field) {
                if (isset($theme->$field) && !in_array($theme->$field, ['Inter', 'Poppins', 'Segoe UI', 'Georgia', 'Arial', 'Courier New'], true)) {
                    throw new PortfolioException(400, 'Unsupported theme font.');
                }
            }
        }
        if (!in_array($appearance->defaultThemeId ?? 'lagoon', $ids, true)) {
            throw new PortfolioException(400, 'Default theme must exist in the library.');
        }
        if (strlen(json_encode($appearance, JSON_THROW_ON_ERROR)) > 65536) {
            throw new PortfolioException(400, 'Appearance configuration is too large.');
        }
    }
}
